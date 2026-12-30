<?php
namespace App\Models;

use App\Services\GoogleOAuth;
use Illuminate\Database\Eloquent\Model;

class GoogleConnection extends Model
{
    protected $fillable = ['access_token', 'refresh_token', 'expires_at', 'scopes'];
    protected $hidden = ['access_token', 'refresh_token'];

    protected function casts(): array
    {
        return ['access_token' => 'encrypted', 'refresh_token' => 'encrypted', 'expires_at' => 'datetime'];
    }

    public function hasScope(string $scope): bool
    {
        return in_array($scope, array_filter(explode(' ', (string) $this->scopes)), true);
    }

    /** Connections stored before scope tracking existed always had the Business Profile scope. */
    public function hasBusinessAccess(): bool
    {
        return $this->scopes === null || $this->hasScope(GoogleOAuth::BUSINESS);
    }

    public function hasAnalyticsAccess(): bool
    {
        return $this->hasScope(GoogleOAuth::ANALYTICS);
    }
}
