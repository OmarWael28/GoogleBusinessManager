<?php
namespace App\Jobs;

use App\Exceptions\ReconnectRequired;
use App\Models\Location;
use App\Models\ScheduledPost;
use App\Models\User;
use App\Contracts\BusinessProvider;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use App\Support\GoogleError;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Str;
use Throwable;

class PublishPost implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public const MAX_ATTEMPTS = 5;

    public function __construct(public int $postId) {}

    public static function statusFor(array $post): string
    {
        return match ($post['state'] ?? null) {
            'SCHEDULED' => 'scheduled', 'PROCESSING' => 'processing', 'REJECTED' => 'rejected', default => 'published',
        };
    }

    public function handle(BusinessProvider $google): void
    {
        // Atomic claim: only one worker can move a post out of "queued".
        if (! ScheduledPost::whereKey($this->postId)->where('status', 'queued')->update(['status' => 'publishing'])) {
            return;
        }
        $post = ScheduledPost::findOrFail($this->postId);
        $connection = User::find($post->user_id)?->connection;
        if (! $connection || ! Location::where('user_id', $post->user_id)->whereNull('removed_at')->find($post->location_id)) {
            $post->update(['status' => 'failed', 'error' => 'Google is disconnected or the location is no longer available.']);
            return;
        }
        try {
            $google->ready($connection);
        } catch (ReconnectRequired $e) {
            $post->update(['status' => 'failed', 'error' => $e->getMessage()]);
            return;
        } catch (Throwable $e) {
            // Nothing has been sent yet, so trying again cannot create a duplicate.
            $this->retryLater($post, GoogleError::message($e), 1);
            return;
        }
        if (isset($post->payload['media'][0]['sourceUrl'])) {
            \App\Models\Media::where('user_id', $post->user_id)->get()
                ->filter(fn ($m) => str_ends_with($post->payload['media'][0]['sourceUrl'], '/'.$m->path))
                ->each(fn ($m) => $m->forceFill(['locked_at' => now()])->save());
        }
        try {
            $result = $google->create($connection, Location::findOrFail($post->location_id), $post->payload);
            $post->update(['status' => self::statusFor($result), 'google_name' => $result['name'] ?? null, 'error' => null]);
        } catch (Throwable $e) {
            $code = $e instanceof RequestException ? $e->response->status() : 0;
            logger()->warning('Post publishing failed', ['post' => $post->id, 'status' => $code, 'type' => $e::class]);
            // 429 was refused outright, so it is safe to retry. Timeouts and 5xx may have published: never resend them.
            if ($code === 429) {
                $this->retryLater($post, GoogleError::message($e), 5);
            } elseif ($code >= 400 && $code < 500) {
                $post->update(['status' => 'failed', 'error' => Str::limit(GoogleError::message($e), 250)]);
            } else {
                $post->update(['status' => 'unknown', 'error' => 'No clear answer from Google. The post may be live; checking automatically.']);
            }
        }
    }

    private function retryLater(ScheduledPost $post, string $reason, int $minutes): void
    {
        $attempts = $post->attempts + 1;
        $post->update([
            'attempts' => $attempts,
            'status' => $attempts >= self::MAX_ATTEMPTS ? 'failed' : 'pending',
            'publish_at' => now()->addMinutes($minutes * $attempts),
            'error' => Str::limit($reason, 250),
        ]);
    }
}
