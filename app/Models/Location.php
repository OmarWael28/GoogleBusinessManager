<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Location extends Model
{
    public $timestamps = false;
    protected $fillable = ['user_id', 'account_name', 'account_title', 'name', 'title', 'address', 'removed_at'];

    protected function casts(): array
    {
        return ['removed_at' => 'datetime'];
    }
}
