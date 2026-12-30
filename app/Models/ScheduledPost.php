<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ScheduledPost extends Model
{
    protected $fillable = ['user_id', 'location_id', 'payload', 'publish_at', 'status', 'google_name', 'error', 'attempts'];
    protected function casts(): array
    {
        return ['payload' => 'array', 'publish_at' => 'datetime'];
    }
}
