<?php
namespace Tests\Feature;

use App\Contracts\BusinessProvider;
use App\Exceptions\ReconnectRequired;
use App\Jobs\PublishPost;
use App\Jobs\ReconcilePost;
use App\Models\GoogleConnection;
use App\Models\Location;
use App\Models\Media;
use App\Models\ScheduledPost;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class BugFixRegressionTest extends TestCase
{
    use RefreshDatabase;

    private User $user;
    private Location $location;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        $this->user = User::create(['google_sub' => '1', 'email' => 'a@example.com', 'name' => 'A']);
        $this->user->connection()->create(['access_token' => 'tok', 'refresh_token' => 'ref', 'expires_at' => now()->addHour()]);
        $this->location = Location::create([
            'user_id' => $this->user->id,
            'account_name' => 'accounts/1',
            'account_title' => 'Acme',
            'name' => 'locations/1',
            'title' => 'Shop',
        ]);
        $this->actingAs($this->user);
    }

    public function test_retry_without_google_connection_redirects_instead_of_500(): void
    {
        $post = ScheduledPost::create([
            'user_id' => $this->user->id,
            'location_id' => $this->location->id,
            'payload' => ['summary' => 'Hi'],
            'publish_at' => now(),
            'status' => 'failed',
        ]);
        $this->user->connection()->delete();
        $this->user->unsetRelation('connection');

        $this->post("/locations/{$this->location->id}/queued/{$post->id}/retry")
            ->assertRedirect('/dashboard')
            ->assertSessionHas('error', 'Connect Google first.');
        $this->assertSame('failed', $post->fresh()->status);
    }

    public function test_deleted_connection_during_refresh_throws_reconnect_required_not_500(): void
    {
        $connection = $this->user->connection;
        $connection->update(['expires_at' => now()->subMinute()]);
        GoogleConnection::whereKey($connection->id)->delete();

        $this->expectException(ReconnectRequired::class);
        app(BusinessProvider::class)->ready($connection);
    }

    public function test_token_refresh_persists_rotated_refresh_token(): void
    {
        $connection = $this->user->connection;
        $connection->update(['expires_at' => now()->subMinute()]);
        Http::fake([
            'oauth2.googleapis.com/token' => Http::response([
                'access_token' => 'new-access',
                'refresh_token' => 'rotated-refresh',
                'expires_in' => 3600,
            ]),
        ]);

        app(BusinessProvider::class)->ready($connection);

        $fresh = $connection->fresh();
        $this->assertSame('new-access', $fresh->access_token);
        $this->assertSame('rotated-refresh', $fresh->refresh_token);
    }

    public function test_failed_reply_restores_old_comment_only_on_the_failed_review(): void
    {
        Http::fake([
            '*/reviews/a/reply' => Http::response([], 429),
            '*/reviewSummary' => Http::response(['averageRating' => 4.5, 'reviewCount' => 2]),
            '*/reviews*' => Http::response(['reviews' => [
                ['name' => 'locations/1/reviews/a', 'starRating' => 5, 'comment' => 'Great'],
                ['name' => 'locations/1/reviews/b', 'starRating' => 4, 'comment' => 'Good',
                    'reviewReply' => ['comment' => 'Existing reply']],
            ]]),
        ]);

        $this->from("/locations/{$this->location->id}/reviews")
            ->followingRedirects()
            ->put("/locations/{$this->location->id}/reviews/a/reply", ['comment' => 'Unsent draft for A'])
            ->assertOk()
            ->assertSee('>Unsent draft for A</textarea>', false)
            ->assertSee('>Existing reply</textarea>', false);
    }

    public function test_media_of_failed_post_is_kept_until_dismissed_and_publish_locks_it(): void
    {
        Storage::fake('public');
        $media = Media::create(['user_id' => $this->user->id, 'path' => 'posts/testimg.jpg']);
        Storage::disk('public')->put($media->path, 'bytes');

        $post = ScheduledPost::create([
            'user_id' => $this->user->id,
            'location_id' => $this->location->id,
            'payload' => [
                'summary' => 'With photo',
                'media' => [['mediaFormat' => 'PHOTO', 'sourceUrl' => 'https://example.com/storage/posts/testimg.jpg']],
            ],
            'publish_at' => now(),
            'status' => 'failed',
        ]);

        $this->assertFalse($media->remove());
        Storage::disk('public')->assertExists($media->path);

        $this->get('/media')->assertOk()->assertSee('Used by a queued or failed post, kept.');

        // Publishing locks the media record via targeted lookup.
        Http::fake(['mybusiness.googleapis.com/*' => Http::response(['name' => 'accounts/1/locations/1/localPosts/p1', 'state' => 'LIVE'])]);
        $post->update(['status' => 'queued']);
        PublishPost::dispatchSync($post->id);
        $this->assertNotNull($media->fresh()->locked_at);

        // An unlocked failed post's media becomes removable once the post is dismissed.
        $media2 = Media::create(['user_id' => $this->user->id, 'path' => 'posts/other.jpg']);
        Storage::disk('public')->put($media2->path, 'bytes');
        $post2 = ScheduledPost::create([
            'user_id' => $this->user->id,
            'location_id' => $this->location->id,
            'payload' => [
                'summary' => 'Failed',
                'media' => [['mediaFormat' => 'PHOTO', 'sourceUrl' => 'https://example.com/storage/posts/other.jpg']],
            ],
            'publish_at' => now(),
            'status' => 'failed',
        ]);
        $this->assertFalse($media2->remove());
        $post2->update(['status' => 'dismissed']);
        $this->assertTrue($media2->remove());
        Storage::disk('public')->assertMissing($media2->path);
    }

    public function test_deleting_google_post_with_underscore_does_not_match_wildcard_google_name(): void
    {
        $target = ScheduledPost::create([
            'user_id' => $this->user->id,
            'location_id' => $this->location->id,
            'payload' => ['summary' => 'A'],
            'publish_at' => now(),
            'status' => 'published',
            'google_name' => 'accounts/1/locations/1/localPosts/abc_123',
        ]);
        $other = ScheduledPost::create([
            'user_id' => $this->user->id,
            'location_id' => $this->location->id,
            'payload' => ['summary' => 'B'],
            'publish_at' => now(),
            'status' => 'published',
            'google_name' => 'accounts/1/locations/1/localPosts/abcX123',
        ]);
        Http::fake(['mybusiness.googleapis.com/v4/accounts/1/locations/1/localPosts/abc_123' => Http::response([], 200)]);

        $this->delete("/locations/{$this->location->id}/posts/abc_123")->assertRedirect();

        $this->assertSame('deleted', $target->fresh()->status);
        $this->assertSame('published', $other->fresh()->status);
    }

    public function test_stats_renders_distribution_even_when_summary_fails(): void
    {
        Http::fake([
            '*/reviewSummary' => Http::response([], 503),
            '*/reviews*' => Http::response(['reviews' => [
                ['name' => 'locations/1/reviews/a', 'starRating' => 5],
            ]]),
        ]);

        $res = $this->get("/locations/{$this->location->id}/stats")
            ->assertOk()
            ->assertSee('Summary unavailable right now.');

        $this->assertSame([5 => 1, 4 => 0, 3 => 0, 2 => 0, 1 => 0], $res->viewData('counts'));
    }

    public function test_reconcile_post_matches_delayed_unknown_posts(): void
    {
        $post = ScheduledPost::create([
            'user_id' => $this->user->id,
            'location_id' => $this->location->id,
            'payload' => ['summary' => 'Delayed post'],
            'publish_at' => now()->subDays(5),
            'status' => 'unknown',
        ]);
        Http::fake([
            'mybusiness.googleapis.com/v4/accounts/1/locations/1/localPosts*' => Http::response([
                'localPosts' => [
                    [
                        'name' => 'accounts/1/locations/1/localPosts/live99',
                        'summary' => 'Delayed post',
                        'state' => 'LIVE',
                        'createTime' => now()->subMinute()->toIso8601String(),
                    ],
                ],
            ]),
        ]);

        ReconcilePost::dispatchSync($post->id);
        $this->assertSame('published', $post->fresh()->status);
        $this->assertSame('accounts/1/locations/1/localPosts/live99', $post->fresh()->google_name);
    }

    public function test_reconcile_post_caps_pagination(): void
    {
        $post = ScheduledPost::create([
            'user_id' => $this->user->id,
            'location_id' => $this->location->id,
            'payload' => ['summary' => 'Never found'],
            'publish_at' => now(),
            'status' => 'unknown',
        ]);
        Http::fake([
            'mybusiness.googleapis.com/v4/accounts/1/locations/1/localPosts*' => Http::response([
                'localPosts' => [],
                'nextPageToken' => 'loop',
            ]),
        ]);

        ReconcilePost::dispatchSync($post->id);
        Http::assertSentCount(ReconcilePost::MAX_PAGES);
        $this->assertSame('unknown', $post->fresh()->status);
    }

    public function test_offer_post_ignores_action_and_url_and_removed_location_blocks_reschedule(): void
    {
        Queue::fake();
        $this->post("/locations/{$this->location->id}/posts", [
            'type' => 'OFFER',
            'title' => 'Winter Sale',
            'start' => '2027-01-10',
            'end' => '2027-01-15',
            'summary' => 'Save 20%',
            'action' => 'BOOK',
            'timezone' => 'UTC',
        ])->assertRedirect("/locations/{$this->location->id}/posts");

        $created = ScheduledPost::sole();
        $this->assertArrayNotHasKey('callToAction', $created->payload);

        $pending = ScheduledPost::create([
            'user_id' => $this->user->id,
            'location_id' => $this->location->id,
            'payload' => ['summary' => 'Later'],
            'publish_at' => now()->addDay(),
            'status' => 'pending',
        ]);
        $this->location->update(['removed_at' => now()]);

        $this->patch("/locations/{$this->location->id}/queued/{$pending->id}", [
            'publish_at' => now()->addDays(2)->format('Y-m-d\TH:i'),
            'timezone' => 'UTC',
        ])->assertNotFound();
    }

    public function test_native_scheduled_post_displays_google_scheduled_time(): void
    {
        Queue::fake();
        config(['google.native_scheduling' => true]);
        $this->travelTo('2027-01-01 08:00:00 UTC');
        $this->user->connection->update(['expires_at' => now()->addHour()]);

        $this->post("/locations/{$this->location->id}/posts", [
            'type' => 'STANDARD',
            'summary' => 'Native scheduled update',
            'publish_at' => '2027-01-10T10:00',
            'timezone' => 'UTC',
        ])->assertRedirect("/locations/{$this->location->id}/posts");

        Http::fake(['mybusiness.googleapis.com/*' => Http::response(['localPosts' => []])]);
        $this->get("/locations/{$this->location->id}/posts")
            ->assertOk()
            ->assertSee('2027-01-10T10:00:00+00:00');
    }
}
