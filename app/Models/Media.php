<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

class Media extends Model
{
    protected $table = 'media';
    protected $fillable = ['user_id', 'path'];

    /** Once publishing was attempted (locked_at), the file is kept for good. */
    public function remove(): bool
    {
        $waiting = ScheduledPost::where('user_id', $this->user_id)->whereIn('status', ['pending', 'queued', 'publishing'])->get()
            ->contains(fn ($p) => str_ends_with($p->payload['media'][0]['sourceUrl'] ?? '', '/'.$this->path));
        if ($waiting || $this->locked_at) {
            return false;
        }
        Storage::disk('public')->delete($this->path);
        $this->delete();

        return true;
    }
}
