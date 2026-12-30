<?php
namespace App\Services;

use App\Exceptions\ReconnectRequired;
use App\Models\GoogleConnection;
use Carbon\CarbonInterface;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

class GoogleBusiness
{
    private const REVIEWS = 'https://businessprofilereviews.googleapis.com/v1alpha/';
    private const PERFORMANCE = 'https://businessprofileperformance.googleapis.com/v1/';
    private const MAX_PAGES = 50;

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
        $t = $response->throw()->json() ?? [];
        $update = [
            'access_token' => $t['access_token'],
            'expires_at' => now()->addSeconds((int) ($t['expires_in'] ?? 3600)),
        ];
        if (! empty($t['refresh_token'])) {
            $update['refresh_token'] = $t['refresh_token'];
        }
        $c->update($update);
    }

    protected function client(GoogleConnection $c): PendingRequest
    {
        if ($c->expires_at->lte(now()->addMinute())) {
            // One refresh at a time; re-read in case another request already refreshed or deleted a revoked grant.
            $token = Cache::lock("google-refresh:{$c->id}", 30)->block(15, function () use ($c) {
                $fresh = $c->fresh();
                if (! $fresh) {
                    throw new ReconnectRequired('Google access was revoked. Reconnect Google.');
                }
                $this->refreshToken($fresh);
                $c->setRawAttributes($fresh->getAttributes(), true);

                return $fresh->access_token;
            });

            return Http::withToken($token)->timeout(15)->acceptJson();
        }

        return Http::withToken($c->access_token)->timeout(15)->acceptJson();
    }

    protected function all(GoogleConnection $c, string $url, string $key, array $query): array
    {
        $items = [];
        $pages = 0;
        do {
            $page = $this->client($c)->get($url, $query)->throw()->json() ?? [];
            $items = array_merge($items, $page[$key] ?? []);
            $query['pageToken'] = $page['nextPageToken'] ?? null;
        } while ($query['pageToken'] && ++$pages < self::MAX_PAGES);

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

    public function dailyMetrics(GoogleConnection $c, string $location, array $metrics, CarbonInterface $start, CarbonInterface $end): array
    {
        // Google expects repeated dailyMetrics=... keys, not PHP's dailyMetrics[0]=... syntax.
        $parts = array_map(fn (string $m) => 'dailyMetrics='.rawurlencode($m), array_values($metrics));
        $parts[] = http_build_query([
            'dailyRange.start_date.year' => $start->year,
            'dailyRange.start_date.month' => $start->month,
            'dailyRange.start_date.day' => $start->day,
            'dailyRange.end_date.year' => $end->year,
            'dailyRange.end_date.month' => $end->month,
            'dailyRange.end_date.day' => $end->day,
        ], '', '&', PHP_QUERY_RFC3986);

        return $this->client($c)
            ->get(self::PERFORMANCE."$location:fetchMultiDailyMetricsTimeSeries?".implode('&', $parts))
            ->throw()
            ->json() ?? [];
    }

    public function searchKeywords(
        GoogleConnection $c,
        string $location,
        CarbonInterface $startMonth,
        CarbonInterface $endMonth,
        ?string $page = null,
        int $pageSize = 100,
    ): array {
        $query = array_filter([
            'monthlyRange.start_month.year' => $startMonth->year,
            'monthlyRange.start_month.month' => $startMonth->month,
            'monthlyRange.end_month.year' => $endMonth->year,
            'monthlyRange.end_month.month' => $endMonth->month,
            'pageSize' => max(1, min(100, $pageSize)),
            'pageToken' => $page,
        ], fn ($v) => $v !== null && $v !== '');

        return $this->client($c)
            ->get(self::PERFORMANCE."$location/searchkeywords/impressions/monthly", $query)
            ->throw()
            ->json() ?? [];
    }
}
