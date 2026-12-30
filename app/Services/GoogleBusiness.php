<?php
namespace App\Services;

use App\Exceptions\ReconnectRequired;
use App\Models\GoogleConnection;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

class GoogleBusiness
{
    private const REVIEWS = 'https://businessprofilereviews.googleapis.com/v1alpha/';

    private function refreshToken(GoogleConnection $c): void
    {
        if ($c->expires_at->gt(now()->addMinute())) {
            return;
        }
        if (! $c->refresh_token) {
            throw new ReconnectRequired('The Google sign-in expired. Reconnect Google.');
        }
        $response = Http::asForm()->timeout(10)->post('https://oauth2.googleapis.com/token', [
            'client_id' => config('google.client_id'),
            'client_secret' => config('google.client_secret'),
            'refresh_token' => $c->refresh_token,
            'grant_type' => 'refresh_token',
        ]);
        if ($response->json('error') === 'invalid_grant') {
            $c->delete();
            throw new ReconnectRequired('Google access was revoked. Reconnect Google.');
        }
        $t = $response->throw()->json();
        $c->update(['access_token' => $t['access_token'], 'expires_at' => now()->addSeconds($t['expires_in'])]);
    }

    protected function client(GoogleConnection $c): PendingRequest
    {
        if ($c->expires_at->lte(now()->addMinute())) {
            // One refresh at a time; re-read in case another request already did it.
            Cache::lock("google-refresh:{$c->id}", 30)->block(15, fn () => $this->refreshToken($c->refresh()));
        }

        return Http::withToken($c->access_token)->timeout(15)->acceptJson();
    }

    private function all(GoogleConnection $c, string $url, string $key, array $query): array
    {
        $items = [];
        do {
            $page = $this->client($c)->get($url, $query)->throw()->json();
            $items = array_merge($items, $page[$key] ?? []);
            $query['pageToken'] = $page['nextPageToken'] ?? null;
        } while ($query['pageToken']);

        return $items;
    }

    public function accounts(GoogleConnection $c): array
    {
        return $this->all($c, 'https://mybusinessaccountmanagement.googleapis.com/v1/accounts', 'accounts', ['pageSize' => 20]);
    }

    public function locations(GoogleConnection $c, string $account): array
    {
        return $this->all($c, "https://mybusinessbusinessinformation.googleapis.com/v1/$account/locations", 'locations',
            ['readMask' => 'name,title,storefrontAddress', 'pageSize' => 100]);
    }

    public function reviews(GoogleConnection $c, string $location, ?string $page): array
    {
        return $this->client($c)->get(self::REVIEWS."$location/reviews",
            array_filter(['pageSize' => 50, 'pageToken' => $page]))->throw()->json() ?? [];
    }

    public function summary(GoogleConnection $c, string $location): array
    {
        return $this->client($c)->get(self::REVIEWS."$location/reviewSummary")->throw()->json() ?? [];
    }

    public function reply(GoogleConnection $c, string $location, string $review, ?string $comment): void
    {
        $url = self::REVIEWS."$location/reviews/$review/reply";
        $comment === null
            ? $this->client($c)->delete($url)->throw()
            : $this->client($c)->patch($url, ['comment' => $comment])->throw();
    }
}
