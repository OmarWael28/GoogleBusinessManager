<?php
namespace App\Jobs;

use App\Contracts\BusinessProvider;
use App\Models\Location;
use App\Models\ScheduledPost;
use App\Models\User;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Carbon;

/** Reads recent pages of Google posts. Marks a match only if exactly one exists. Never resends. */
class ReconcilePost implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public const MAX_PAGES = 10;

    public function __construct(public int $postId) {}

    public function uniqueId(): string
    {
        return (string) $this->postId;
    }

    public function handle(BusinessProvider $google): void
    {
        $post = ScheduledPost::where('status', 'unknown')->find($this->postId);
        $connection = $post ? User::find($post->user_id)?->connection : null;
        $location = $post ? Location::where('user_id', $post->user_id)->find($post->location_id) : null;
        if (! $connection || ! $location || ! isset($post->payload['summary'])) {
            return;
        }
        try {
            $this->match($google, $connection, $location, $post);
        } catch (\Throwable $e) {
            // The post stays "unknown" and the next run checks again.
            logger()->warning('Post check failed', ['post' => $post->id, 'type' => $e::class]);
        }
    }

    private function match(BusinessProvider $google, $connection, Location $location, ScheduledPost $post): void
    {
        $matches = [];
        $page = null;
        $pages = 0;
        $earliest = ($post->updated_at && $post->updated_at->lt($post->publish_at)
            ? $post->updated_at
            : $post->publish_at)->copy()->subMinutes(5);

        do {
            $data = $google->list($connection, $location, $page);
            foreach ($data['localPosts'] ?? [] as $live) {
                if (($live['summary'] ?? null) === $post->payload['summary'] && isset($live['createTime'], $live['name'])
                    && Carbon::parse($live['createTime'])->gte($earliest)
                    && ! ScheduledPost::where('google_name', $live['name'])->exists()) {
                    $matches[] = $live;
                }
            }
            $page = $data['nextPageToken'] ?? null;
        } while ($page && ++$pages < self::MAX_PAGES);

        if (count($matches) === 1) {
            $post->update(['status' => PublishPost::statusFor($matches[0]), 'google_name' => $matches[0]['name'], 'error' => null]);
        }
    }
}
