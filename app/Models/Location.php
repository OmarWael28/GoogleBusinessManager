<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Location extends Model
{
    public $timestamps = false;
    protected $fillable = ['user_id', 'account_name', 'account_title', 'name', 'title', 'address', 'removed_at', 'analytics_property_id'];

    protected function casts(): array
    {
        return ['removed_at' => 'datetime'];
    }

    public function analyticsProperty(): BelongsTo
    {
        return $this->belongsTo(AnalyticsProperty::class);
    }
}
