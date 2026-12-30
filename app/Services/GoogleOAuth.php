<?php
namespace App\Services;

use Illuminate\Support\Facades\Http;

class GoogleOAuth
{
    public const BUSINESS = 'https://www.googleapis.com/auth/business.manage';
    public const ANALYTICS = 'https://www.googleapis.com/auth/analytics.readonly';

    public function url(string $state, bool $business, ?string $hint = null): string
    {
        return 'https://accounts.google.com/o/oauth2/v2/auth?'.http_build_query(array_filter([
            'client_id' => config('google.client_id'),
            'redirect_uri' => config('google.redirect_uri'),
            'response_type' => 'code',
            'scope' => 'openid email profile'.($business ? ' '.self::BUSINESS.' '.self::ANALYTICS : ''),
            'state' => $state,
            'include_granted_scopes' => 'true',
            'access_type' => $business ? 'offline' : null,
            'prompt' => $business ? 'consent' : null,
            'login_hint' => $hint,
        ]));
    }

    public function exchange(string $code): array
    {
        return Http::asForm()->timeout(10)->post('https://oauth2.googleapis.com/token', [
            'code' => $code,
            'client_id' => config('google.client_id'),
            'client_secret' => config('google.client_secret'),
            'redirect_uri' => config('google.redirect_uri'),
            'grant_type' => 'authorization_code',
        ])->throw()->json();
    }

    public function identity(string $accessToken): array
    {
        return Http::withToken($accessToken)->timeout(10)
            ->get('https://openidconnect.googleapis.com/v1/userinfo')->throw()->json();
    }

    public function revoke(string $token): bool
    {
        return Http::asForm()->timeout(10)
            ->post('https://oauth2.googleapis.com/revoke', ['token' => $token])->successful();
    }
}
