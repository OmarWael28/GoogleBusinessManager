<?php
namespace App\Models;

use Illuminate\Foundation\Auth\User as Authenticatable;

class User extends Authenticatable
{
    protected $fillable = ['google_sub', 'email', 'name', 'avatar'];
    protected $hidden = ['remember_token'];

    public function connection()
    {
        return $this->hasOne(GoogleConnection::class);
    }
}
