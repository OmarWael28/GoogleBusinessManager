<?php
namespace Tests\Feature;

use App\Jobs\PublishPost;
use App\Models\Location;
use App\Models\ScheduledPost;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class WorkflowTest extends TestCase
{
    use RefreshDatabase;

    private User $user;
    private Location $location;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        $this->user = User::create(['google_sub' => '1', 'email' => 'a@example.com', 'name' => 'A']);
        $this->user->connection()->create(['access_token' => 'a', 'refresh_token' => 'r', 'expires_at' => now()->addHour()]);
        $this->location = Location::create(['user_id' => $this->user->id, 'account_name' => 'accounts/1',
            'account_title' => 'Acme', 'name' => 'locations/1', 'title' => 'Shop']);
        $this->actingAs($this->user);
    }

    private function url(string $rest): string
    {
        return "/locations/{$this->location->id}/$rest";
    }

    private function queued(string $status, array $extra = []): ScheduledPost
    {
        return ScheduledPost::create($extra + ['user_id' => $this->user->id, 'location_id' => $this->location->id,
            'payload' => ['summary' => 'Hello'], 'publish_at' => now(), 'status' => $status]);
    }

    private function form(array $extra = []): array
    {
        return $extra + ['type' => 'STANDARD', 'summary' => 'News', 'timezone' => 'Africa/Cairo',
            'form_id' => '0b6f3f0e-5a57-4f43-9a3c-0d7b8f7a1c11'];
    }

    private function fakeReviews(): void
    {
        Http::fake([
            '*/reviews/a' => Http::response(['name' => 'locations/1/reviews/a', 'starRating' => 5]),
            '*/reviewSummary' => Http::response(['averageRating' => 4.5, 'reviewCount' => 2]),
            '*/reviews*' => Http::response(['reviews' => [
                ['name' => 'locations/1/reviews/a', 'starRating' => 5, 'comment' => 'Lovely'],
                ['name' => 'locations/1/reviews/b', 'starRating' => 4, 'comment' => 'Fine',
                    'reviewReply' => ['comment' => 'Thanks', 'reviewReplyState' => 'REJECTED']],
            ]]),
        ]);
    }

    public function test_numeric_star_ratings_are_counted(): void
    {
        $this->fakeReviews();
        $counts = $this->get($this->url('stats'))->assertOk()->viewData('counts');

        $this->assertSame([5 => 1, 4 => 1, 3 => 0, 2 => 0, 1 => 0], $counts);
    }

    public function test_reviews_page_filters_unanswered_and_shows_rejected_replies(): void
    {
        $this->fakeReviews();
        $this->get($this->url('reviews'))->assertOk()->assertSee('Google rejected this reply');
        $this->get($this->url('reviews?filter=unanswered'))->assertSee('Lovely')->assertDontSee('Thanks');
        $this->get($this->url('reviews/a'))->assertOk();
    }

    public function test_failed_reply_keeps_the_typed_text(): void
    {
        Http::fake(['*' => Http::response([], 429)]);

        $this->from($this->url('reviews'))->put($this->url('reviews/a/reply'), ['comment' => 'My answer'])
            ->assertRedirect($this->url('reviews'))->assertSessionHas('error');
        $this->assertSame('My answer', session()->getOldInput('comment'));
    }

    public function test_posts_page_still_shows_the_queue_when_google_fails(): void
    {
        Http::fake(['*' => Http::response([], 503)]);
        $this->queued('pending', ['publish_at' => now()->addDay()]);

        $this->get($this->url('posts'))->assertOk()->assertSee('Cancel post')->assertSee('temporary problem');
    }

    public function test_post_is_queued_once_even_if_submitted_twice(): void
    {
        Queue::fake();
        $this->post($this->url('posts'), $this->form());
        $this->post($this->url('posts'), $this->form());

        $this->assertSame(1, ScheduledPost::count());
        $this->assertSame('queued', ScheduledPost::first()->status);
        Queue::assertPushed(PublishPost::class, 1);
    }

    public function test_schedule_uses_the_users_zone_and_rejects_the_past(): void
    {
        $this->travelTo('2027-01-10 08:00:00 UTC');
        $this->post($this->url('posts'), $this->form(['publish_at' => '2027-01-10T09:00']))
            ->assertSessionHasErrors('publish_at');
        $this->post($this->url('posts'), $this->form(['publish_at' => '2027-01-10T12:00']));

        $this->assertSame('2027-01-10 10:00:00', ScheduledPost::sole()->publish_at->format('Y-m-d H:i:s'));
    }

    public function test_quota_errors_retry_a_limited_number_of_times(): void
    {
        Http::fake(['*' => Http::response([], 429)]);
        $post = $this->queued('queued', ['attempts' => PublishPost::MAX_ATTEMPTS - 2]);

        PublishPost::dispatchSync($post->id);
        $this->assertSame('pending', $post->fresh()->status);

        $post->fresh()->update(['status' => 'queued']);
        PublishPost::dispatchSync($post->id);
        $this->assertSame('failed', $post->fresh()->status);
    }

    public function test_only_failed_posts_can_be_retried(): void
    {
        Queue::fake();
        $failed = $this->queued('failed');
        $unknown = $this->queued('unknown');

        $this->post($this->url("queued/{$failed->id}/retry"));
        $this->post($this->url("queued/{$unknown->id}/retry"));

        $this->assertSame('queued', $failed->fresh()->status);
        $this->assertSame('unknown', $unknown->fresh()->status);
    }

    public function test_sync_keeps_history_of_a_location_google_no_longer_lists(): void
    {
        Http::fake(['mybusinessaccountmanagement.googleapis.com/*' => Http::response(['accounts' => []])]);
        $post = $this->queued('pending');

        $this->post('/locations/sync')->assertRedirect('/locations');

        $this->assertNotNull($this->location->fresh()->removed_at);
        $this->assertSame('failed', $post->fresh()->status);
    }

    public function test_revoked_access_leads_back_to_the_dashboard(): void
    {
        $this->user->connection->update(['expires_at' => now()->subMinute()]);
        Http::fake(['oauth2.googleapis.com/*' => Http::response(['error' => 'invalid_grant'], 400)]);

        $this->get($this->url('reviews'))->assertRedirect('/dashboard')->assertSessionHas('error');
        $this->assertDatabaseCount('google_connections', 0);
    }

    public function test_dashboard_warns_when_the_scheduler_is_not_running(): void
    {
        $this->queued('pending', ['publish_at' => now()->addDay()]);

        $this->get('/dashboard')->assertOk()->assertSee('scheduler is not running');
        $this->artisan('schedule:run');
        $this->get('/dashboard')->assertDontSee('scheduler is not running');
    }

    public function test_every_main_page_renders(): void
    {
        foreach (['/dashboard', '/locations', '/media', '/settings'] as $page) {
            $this->get($page)->assertOk();
        }
    }
}
