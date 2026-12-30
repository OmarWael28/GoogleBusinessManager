<?php
namespace Tests\Feature;

use App\Contracts\BusinessProvider;
use App\Models\Location;
use App\Models\Media;
use App\Models\ScheduledPost;
use App\Models\User;
use App\Services\GooglePosts;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AuthorizationTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $sub): User
    {
        $u = User::create(['google_sub' => $sub, 'email' => "$sub@example.com", 'name' => $sub]);
        $u->connection()->create(['access_token' => "token-$sub", 'refresh_token' => 'r', 'expires_at' => now()->addHour()]);

        return $u;
    }

    private function location(User $u): Location
    {
        return Location::create(['user_id' => $u->id, 'account_name' => 'accounts/1', 'account_title' => 'X',
            'name' => "locations/{$u->id}", 'title' => 'Shop']);
    }

    public function test_other_users_are_blocked_on_every_route_and_policy(): void
    {
        Http::fake();
        [$a, $b] = [$this->user('a'), $this->user('b')];
        [$la, $lb] = [$this->location($a), $this->location($b)];
        $post = ScheduledPost::create(['user_id' => $a->id, 'location_id' => $la->id, 'payload' => [], 'publish_at' => now()->addDay()]);
        $media = Media::create(['user_id' => $a->id, 'path' => 'posts/a.jpg']);
        $this->actingAs($b);
        $base = "/locations/{$la->id}";

        foreach ([['get', 'reviews'], ['get', 'posts'], ['post', 'posts'], ['put', 'reviews/r/reply'],
            ['delete', 'reviews/r/reply'], ['patch', 'posts/p'], ['delete', 'posts/p'], ['delete', "queued/{$post->id}"]] as [$method, $path]) {
            $this->{$method}("$base/$path")->assertNotFound();
        }
        // Own location combined with someone else's scheduled post.
        $this->delete("/locations/{$lb->id}/queued/{$post->id}")->assertNotFound();

        foreach ([$la, $post, $media, $a->connection] as $model) {
            $this->assertFalse($b->can('view', $model));
            $this->assertTrue($a->can('delete', $model));
        }
        $this->assertSame('pending', $post->fresh()->status);
        Http::assertNothingSent();
    }

    public function test_tokens_are_encrypted_and_revoked_grant_is_removed(): void
    {
        $u = $this->user('a');
        $this->assertNotSame('token-a', $u->connection->getRawOriginal('access_token'));
        $u->connection->update(['expires_at' => now()->subHour()]);
        Http::fake(['oauth2.googleapis.com/*' => Http::response(['error' => 'invalid_grant'], 400)]);

        $this->actingAs($u)->post('/locations/sync')->assertRedirect()->assertSessionHas('error');
        $this->assertDatabaseCount('google_connections', 0);
    }

    public function test_google_provider_is_bound(): void
    {
        $this->assertInstanceOf(GooglePosts::class, app(BusinessProvider::class));
    }
}
