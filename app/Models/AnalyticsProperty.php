<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class AnalyticsProperty extends Model
{
    public $timestamps = false;

    protected $fillable = ['user_id', 'account_name', 'account_title', 'name', 'title', 'property_type', 'removed_at'];

    protected function casts(): array
    {
        return ['removed_at' => 'datetime'];
    }

    public function propertyId(): string
    {
        return Str::after($this->name, 'properties/');
    }
}
