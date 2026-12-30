<?php
namespace Tests\Feature;

use App\Models\Media;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class MediaTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_owner_deletes_and_published_files_are_kept(): void
    {
        Storage::fake('public');
        [$a, $b] = array_map(fn ($s) => User::create(['google_sub' => $s, 'email' => "$s@example.com", 'name' => $s]), ['a', 'b']);
        $m = Media::create(['user_id' => $a->id, 'path' => 'posts/a.jpg']);
        Storage::disk('public')->put($m->path, 'x');

        $this->actingAs($b)->delete("/media/{$m->id}")->assertNotFound();
        $m->forceFill(['locked_at' => now()])->save();
        $this->actingAs($a)->delete("/media/{$m->id}");
        Storage::disk('public')->assertExists($m->path);
        $this->actingAs($a)->get('/dashboard')->assertOk();
        $this->actingAs($a)->get('/settings')->assertOk();
    }
}
