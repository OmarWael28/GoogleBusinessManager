<?php
namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class GoogleAuthTest extends TestCase
{
    use RefreshDatabase;

    private function signIn()
    {
        return $this->withSession(['oauth' => ['state' => 's', 'business' => true]])
            ->get('/auth/google/callback?state=s&code=c');
    }

    public function test_repeat_sign_in_creates_one_user(): void
    {
        Http::fake([
            'oauth2.googleapis.com/*' => Http::response(['access_token' => 'a', 'expires_in' => 3600, 'scope' => 'openid']),
            'openidconnect.googleapis.com/*' => Http::response(['sub' => '1', 'email' => 'a@example.com']),
        ]);
        $this->signIn()->assertRedirect('/dashboard');
        $this->signIn();
        $this->assertDatabaseCount('users', 1);
        $this->assertDatabaseCount('google_connections', 0);
    }

    public function test_state_mismatch_is_rejected(): void
    {
        $this->get('/auth/google/callback?state=x&code=c')->assertForbidden();
    }

    public function test_dashboard_requires_sign_in(): void
    {
        $this->get('/dashboard')->assertRedirect('/');
    }
}
