<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

class Media extends Model
{
    public const ACTIVE_POST_STATUSES = ['pending', 'queued', 'publishing', 'failed'];

    protected $table = 'media';
    protected $fillable = ['user_id', 'path'];

    public static function pathFromSourceUrl(?string $url): ?string
    {
        if (! is_string($url) || ! preg_match('~/(posts/[^/?#]+)$~', $url, $m)) {
            return null;
        }

        return $m[1];
    }

    /** @return array<string, true> */
    public static function activePathsForUser(int $userId): array
    {
        $paths = [];
        ScheduledPost::where('user_id', $userId)->whereIn('status', self::ACTIVE_POST_STATUSES)->get(['payload'])
            ->each(function (ScheduledPost $post) use (&$paths) {
                if ($path = self::pathFromSourceUrl($post->payload['media'][0]['sourceUrl'] ?? null)) {
                    $paths[$path] = true;
                }
            });

        return $paths;
    }

    /** Once publishing was attempted (locked_at) or while a waiting/retryable post needs it, the file is kept. */
    public function remove(): bool
    {
        if ($this->locked_at) {
            return false;
        }
        $waiting = ScheduledPost::where('user_id', $this->user_id)->whereIn('status', self::ACTIVE_POST_STATUSES)->get(['payload'])
            ->contains(fn ($p) => str_ends_with($p->payload['media'][0]['sourceUrl'] ?? '', '/'.$this->path));
        if ($waiting) {
            return false;
        }
        Storage::disk('public')->delete($this->path);
        $this->delete();

        return true;
    }
}
