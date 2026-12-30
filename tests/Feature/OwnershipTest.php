<?php
namespace Tests\Feature;

use App\Models\Location;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class OwnershipTest extends TestCase
{
    use RefreshDatabase;

    public function test_another_users_location_is_hidden(): void
    {
        Http::fake();
        $a = User::create(['google_sub' => '1', 'email' => 'a@example.com', 'name' => 'A']);
        $b = User::create(['google_sub' => '2', 'email' => 'b@example.com', 'name' => 'B']);
        $l = Location::create(['user_id' => $a->id, 'account_name' => 'accounts/1', 'account_title' => 'X',
            'name' => 'locations/1', 'title' => 'Shop']);

        $this->actingAs($b)->get("/locations/{$l->id}/reviews")->assertNotFound();
        $this->actingAs($b)->put("/locations/{$l->id}/reviews/r1/reply", ['comment' => 'x'])->assertNotFound();
        Http::assertNothingSent();
    }
}
