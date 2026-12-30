<?php
namespace Tests\Feature;

use App\Jobs\PublishPost;
use App\Models\Location;
use App\Models\ScheduledPost;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PublishPostTest extends TestCase
{
    use RefreshDatabase;

    public function test_server_error_is_unknown_and_not_resent(): void
    {
        Http::fake(['mybusiness.googleapis.com/*' => Http::response([], 500)]);
        $u = User::create(['google_sub' => '1', 'email' => 'a@example.com', 'name' => 'A']);
        $u->connection()->create(['access_token' => 'a', 'expires_at' => now()->addHour()]);
        $l = Location::create(['user_id' => $u->id, 'account_name' => 'accounts/1', 'account_title' => 'X',
            'name' => 'locations/1', 'title' => 'Shop']);
        $p = ScheduledPost::create(['user_id' => $u->id, 'location_id' => $l->id, 'status' => 'queued',
            'payload' => ['summary' => 'Hi'], 'publish_at' => now()]);

        PublishPost::dispatchSync($p->id);
        PublishPost::dispatchSync($p->id);

        $this->assertSame('unknown', $p->fresh()->status);
        Http::assertSentCount(1);
    }
}
