<?php
namespace App\Services;

use App\Contracts\AnalyticsProvider;
use App\Contracts\BusinessProvider;
use App\Models\GoogleConnection;
use App\Models\Location;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/** Opt-in local demo provider returning realistic Google Business Profile & GA4 mock data. */
class DemoGoogleProvider implements AnalyticsProvider, BusinessProvider
{
    public function ready(GoogleConnection $c): void {}

    public function accounts(GoogleConnection $c): array
    {
        return [
            ['name' => 'accounts/demo-100', 'accountName' => 'Nile Roast Hospitality'],
        ];
    }

    public function locations(GoogleConnection $c, string $account): array
    {
        return [
            [
                'name' => 'locations/demo-downtown',
                'title' => 'Nile Roast Coffee — Downtown',
                'storefrontAddress' => ['addressLines' => ['14 Talaat Harb St'], 'locality' => 'Cairo'],
            ],
            [
                'name' => 'locations/demo-zamalek',
                'title' => 'Nile Roast Coffee — Zamalek',
                'storefrontAddress' => ['addressLines' => ['28 26th of July Corridor'], 'locality' => 'Cairo'],
            ],
            [
                'name' => 'locations/demo-roastery',
                'title' => 'Nile Roast Micro-Roastery',
                'storefrontAddress' => ['addressLines' => ['5 Industrial Craft Park'], 'locality' => 'New Cairo'],
            ],
        ];
    }

    public function reviews(GoogleConnection $c, string $location, ?string $page): array
    {
        $all = $this->reviewStore($location);

        return ['reviews' => array_values($all)];
    }

    public function summary(GoogleConnection $c, string $location): array
    {
        $all = $this->reviewStore($location);
        $ratings = array_map(fn ($r) => (int) ($r['starRating'] ?? 5), $all);
        $count = count($ratings);

        return [
            'name' => "$location/reviewSummary",
            'averageRating' => $count ? round(array_sum($ratings) / $count, 1) : 0,
            'reviewCount' => $count + ($location === 'locations/demo-downtown' ? 184 : 72),
        ];
    }

    public function reply(GoogleConnection $c, string $location, string $review, ?string $comment): void
    {
        $all = $this->reviewStore($location);
        if (! isset($all[$review])) {
            return;
        }
        if ($comment === null) {
            unset($all[$review]['reviewReply']);
        } else {
            $all[$review]['reviewReply'] = [
                'comment' => $comment,
                'reviewReplyState' => 'APPROVED',
                'updateTime' => now()->toIso8601String(),
            ];
        }
        Cache::put("demo:reviews:{$location}", $all, now()->addDays(7));
    }

    public function review(GoogleConnection $c, string $location, string $id): array
    {
        $all = $this->reviewStore($location);

        return $all[$id] ?? reset($all);
    }

    public function dailyMetrics(GoogleConnection $c, string $location, array $metrics, CarbonInterface $start, CarbonInterface $end): array
    {
        $scale = match ($location) {
            'locations/demo-downtown' => 1.0,
            'locations/demo-zamalek' => 0.78,
            default => 0.45,
        };
        $baseByMetric = [
            'BUSINESS_IMPRESSIONS_DESKTOP_SEARCH' => 42,
            'BUSINESS_IMPRESSIONS_MOBILE_SEARCH' => 135,
            'BUSINESS_IMPRESSIONS_DESKTOP_MAPS' => 28,
            'BUSINESS_IMPRESSIONS_MOBILE_MAPS' => 110,
            'WEBSITE_CLICKS' => 24,
            'CALL_CLICKS' => 11,
            'BUSINESS_DIRECTION_REQUESTS' => 31,
            'MESSAGING_CLICKS' => 5,
            'BUSINESS_BOOKINGS' => 4,
        ];

        $series = [];
        foreach ($metrics as $metric) {
            $base = $baseByMetric[$metric] ?? 5;
            $datedValues = [];
            $cursor = CarbonImmutable::instance($start)->startOfDay();
            $last = CarbonImmutable::instance($end)->startOfDay();
            while ($cursor->lte($last)) {
                $seed = crc32($location.'|'.$metric.'|'.$cursor->toDateString());
                $weekendBoost = in_array($cursor->dayOfWeek, [5, 6], true) ? 1.28 : 1.0;
                $wave = 0.72 + (($seed % 57) / 100);
                $val = (int) round($base * $scale * $weekendBoost * $wave);
                $entry = ['date' => ['year' => $cursor->year, 'month' => $cursor->month, 'day' => $cursor->day]];
                if ($val > 0) {
                    $entry['value'] = (string) $val;
                }
                $datedValues[] = $entry;
                $cursor = $cursor->addDay();
            }
            $series[] = [
                'dailyMetric' => $metric,
                'timeSeries' => ['datedValues' => $datedValues],
            ];
        }

        return ['multiDailyMetricTimeSeries' => [['dailyMetricTimeSeries' => $series]]];
    }

    public function searchKeywords(
        GoogleConnection $c,
        string $location,
        CarbonInterface $startMonth,
        CarbonInterface $endMonth,
        ?string $page = null,
        int $pageSize = 100,
    ): array {
        $months = max(1, (int) $startMonth->diffInMonths($endMonth) + 1);
        $scale = match ($location) {
            'locations/demo-downtown' => 1.0,
            'locations/demo-zamalek' => 0.75,
            default => 0.5,
        };
        $catalog = [
            ['specialty coffee cairo', 460],
            ['coffee shop near me', 390],
            ['nile roast coffee', 340],
            ['best espresso downtown', 255],
            ['iced spanish latte cairo', 210],
            ['cafe with wifi cairo', 188],
            ['pour over coffee bar', 152],
            ['fresh roasted coffee beans', 134],
            ['breakfast cafe downtown', 118],
            ['matcha latte near me', 96],
            ['remote work cafe cairo', 84],
            ['cortado specialty coffee', 71],
            ['artisan croissants cafe', 59],
            ['cold brew delivery cairo', 48],
            ['single origin ethiopian beans', 37],
            ['decaf espresso near me', 24],
            ['v60 coffee shop', 19],
            ['latte art workshop cairo', null],
            ['coffee tasting flight', null],
            ['nitro cold brew cairo', null],
            ['wholesale espresso beans egypt', null],
            ['quiet study cafe open late', null],
        ];

        $counts = [];
        foreach ($catalog as [$kw, $monthly]) {
            if ($monthly === null) {
                $counts[] = ['searchKeyword' => $kw, 'insightsValue' => ['threshold' => '15']];
            } else {
                $val = (int) round($monthly * $months * $scale);
                $counts[] = [
                    'searchKeyword' => $kw,
                    'insightsValue' => $val < 15 ? ['threshold' => '15'] : ['value' => (string) $val],
                ];
            }
        }

        // Split into 2 pages of 15 so pagination and multi-page search can both be seen live.
        $offset = $page === 'demo-page-2' ? 15 : 0;
        $slice = array_slice($counts, $offset, min(15, $pageSize));

        return array_filter([
            'searchKeywordsCounts' => $slice,
            'nextPageToken' => ($offset === 0 && count($counts) > 15) ? 'demo-page-2' : null,
        ]);
    }

    public function post(GoogleConnection $c, Location $l, string $id): array
    {
        $all = $this->postStore($l);

        return $all[$id] ?? reset($all);
    }

    public function list(GoogleConnection $c, Location $l, ?string $page = null): array
    {
        return ['localPosts' => array_values($this->postStore($l))];
    }

    public function create(GoogleConnection $c, Location $l, array $payload): array
    {
        $id = 'demo-'.Str::lower(Str::random(8));
        $all = $this->postStore($l);
        $post = [
            'name' => "{$l->account_name}/{$l->name}/localPosts/{$id}",
            'topicType' => $payload['topicType'] ?? 'STANDARD',
            'state' => isset($payload['scheduledTime']) ? 'SCHEDULED' : 'LIVE',
            'summary' => $payload['summary'] ?? '',
            'createTime' => now()->toIso8601String(),
            'searchUrl' => 'https://www.google.com/maps',
        ];
        if (isset($payload['event'])) {
            $post['event'] = $payload['event'];
        }
        if (isset($payload['offer'])) {
            $post['offer'] = $payload['offer'];
        }
        if (isset($payload['callToAction'])) {
            $post['callToAction'] = $payload['callToAction'];
        }
        $all = [$id => $post] + $all;
        Cache::put("demo:posts:{$l->name}", $all, now()->addDays(7));

        return $post;
    }

    public function update(GoogleConnection $c, Location $l, string $id, string $summary): void
    {
        $all = $this->postStore($l);
        if (isset($all[$id])) {
            $all[$id]['summary'] = $summary;
            Cache::put("demo:posts:{$l->name}", $all, now()->addDays(7));
        }
    }

    public function delete(GoogleConnection $c, Location $l, string $id): void
    {
        $all = $this->postStore($l);
        unset($all[$id]);
        Cache::put("demo:posts:{$l->name}", $all, now()->addDays(7));
    }

    public function accountSummaries(GoogleConnection $c): array
    {
        return [
            [
                'name' => 'accountSummaries/demo-ga-1',
                'account' => 'accounts/demo-ga-1',
                'displayName' => 'Nile Roast Digital',
                'propertySummaries' => [
                    [
                        'property' => 'properties/418290311',
                        'displayName' => 'nileroast.com — Main Website',
                        'propertyType' => 'PROPERTY_TYPE_ORDINARY',
                    ],
                    [
                        'property' => 'properties/418290784',
                        'displayName' => 'shop.nileroast.com — Online Store',
                        'propertyType' => 'PROPERTY_TYPE_ORDINARY',
                    ],
                ],
            ],
        ];
    }

    public function batchReport(GoogleConnection $c, string $property, array $requests): array
    {
        $range = $requests[0]['dateRanges'][0] ?? ['startDate' => now()->subDays(30)->toDateString(), 'endDate' => now()->subDay()->toDateString()];
        $start = CarbonImmutable::parse($range['startDate'])->startOfDay();
        $end = CarbonImmutable::parse($range['endDate'])->startOfDay();
        $scale = str_ends_with($property, '311') ? 1.0 : 0.62;

        $dailyRows = [];
        $totalUsers = 0;
        $totalSessions = 0;
        $totalViews = 0;
        $totalKeyEvents = 0;

        $cursor = $end;
        while ($cursor->gte($start)) {
            $seed = crc32($property.'|'.$cursor->toDateString());
            $weekendBoost = in_array($cursor->dayOfWeek, [5, 6], true) ? 1.25 : 1.0;
            $wave = 0.78 + (($seed % 45) / 100);
            $users = (int) round(165 * $scale * $weekendBoost * $wave);
            $sessions = (int) round($users * 1.28);
            $views = (int) round($sessions * 2.65);
            $keyEvents = max(1, (int) round($sessions * 0.032));

            $totalUsers += $users;
            $totalSessions += $sessions;
            $totalViews += $views;
            $totalKeyEvents += $keyEvents;

            $dailyRows[] = [
                'dimensionValues' => [['value' => $cursor->format('Ymd')]],
                'metricValues' => [
                    ['value' => (string) $users],
                    ['value' => (string) $sessions],
                    ['value' => (string) $views],
                    ['value' => (string) $keyEvents],
                ],
            ];
            $cursor = $cursor->subDay();
        }

        // Deduplicated active users over the window are slightly below sum of daily actives.
        $windowUsers = max(1, (int) round($totalUsers * 0.78));
        $newUsers = (int) round($windowUsers * 0.68);
        $engagementRate = str_ends_with($property, '311') ? 0.694 : 0.638;
        $avgDuration = str_ends_with($property, '311') ? 138.0 : 186.0;

        $channelSplits = [
            ['Organic Search', 0.44, 0.74, 0.46],
            ['Direct', 0.24, 0.66, 0.25],
            ['Organic Social', 0.16, 0.62, 0.14],
            ['Referral', 0.10, 0.71, 0.10],
            ['Email', 0.06, 0.77, 0.05],
        ];
        $channelRows = array_map(fn ($c) => [
            'dimensionValues' => [['value' => $c[0]]],
            'metricValues' => [
                ['value' => (string) max(1, (int) round($totalSessions * $c[1]))],
                ['value' => (string) max(1, (int) round($windowUsers * $c[1]))],
                ['value' => (string) $c[2]],
                ['value' => (string) max(0, (int) round($totalKeyEvents * $c[3]))],
            ],
        ], $channelSplits);

        $pageSplits = str_ends_with($property, '311') ? [
            ['/', 0.30, 0.71],
            ['/menu', 0.26, 0.76],
            ['/locations/downtown', 0.17, 0.73],
            ['/locations/zamalek', 0.12, 0.70],
            ['/roastery-tour', 0.09, 0.68],
            ['/contact', 0.06, 0.61],
        ] : [
            ['/beans', 0.34, 0.72],
            ['/products/ethiopia-yirgacheffe', 0.22, 0.75],
            ['/subscriptions', 0.18, 0.69],
            ['/cart', 0.15, 0.64],
            ['/checkout', 0.11, 0.81],
        ];
        $pageRows = array_map(fn ($p) => [
            'dimensionValues' => [['value' => $p[0]]],
            'metricValues' => [
                ['value' => (string) max(1, (int) round($totalViews * $p[1]))],
                ['value' => (string) max(1, (int) round($windowUsers * $p[1] * 0.9))],
                ['value' => (string) $p[2]],
            ],
        ], $pageSplits);

        $deviceRows = [
            ['dimensionValues' => [['value' => 'mobile']], 'metricValues' => [['value' => (string) (int) round($windowUsers * 0.69)], ['value' => (string) (int) round($totalSessions * 0.68)]]],
            ['dimensionValues' => [['value' => 'desktop']], 'metricValues' => [['value' => (string) (int) round($windowUsers * 0.27)], ['value' => (string) (int) round($totalSessions * 0.28)]]],
            ['dimensionValues' => [['value' => 'tablet']], 'metricValues' => [['value' => (string) max(1, (int) round($windowUsers * 0.04))], ['value' => (string) max(1, (int) round($totalSessions * 0.04))]]],
        ];

        return [
            'reports' => [
                [
                    'rows' => [[
                        'metricValues' => [
                            ['value' => (string) $windowUsers],
                            ['value' => (string) $newUsers],
                            ['value' => (string) $totalSessions],
                            ['value' => (string) $totalViews],
                            ['value' => (string) $engagementRate],
                            ['value' => (string) $avgDuration],
                            ['value' => (string) $totalKeyEvents],
                        ],
                    ]],
                ],
                ['rows' => $dailyRows],
                ['rows' => $channelRows],
                ['rows' => $pageRows],
                ['rows' => $deviceRows],
            ],
        ];
    }

    public function realtime(GoogleConnection $c, string $property): array
    {
        return [
            'rows' => [[
                'metricValues' => [['value' => str_ends_with($property, '311') ? '14' : '6']],
            ]],
        ];
    }

    private function reviewStore(string $location): array
    {
        return Cache::remember("demo:reviews:{$location}", now()->addDays(7), fn () => [
            'rev-101' => [
                'name' => "$location/reviews/rev-101",
                'reviewer' => ['displayName' => 'Salma Hassan'],
                'starRating' => 5,
                'comment' => 'Best V60 pour-over in Cairo and super fast Wi-Fi for morning work sessions. Staff is always welcoming!',
                'updateTime' => now()->subHours(5)->toIso8601String(),
            ],
            'rev-102' => [
                'name' => "$location/reviews/rev-102",
                'reviewer' => ['displayName' => 'Omar El-Sayed'],
                'starRating' => 4,
                'comment' => 'Loved the iced Spanish latte and almond croissant. Gets busy after 5 PM so seating can be tight.',
                'updateTime' => now()->subDays(2)->toIso8601String(),
                'reviewReply' => [
                    'comment' => 'Thanks Omar! We just added extra window seating for the evening rush — hope to see you again soon.',
                    'reviewReplyState' => 'APPROVED',
                ],
            ],
            'rev-103' => [
                'name' => "$location/reviews/rev-103",
                'reviewer' => ['displayName' => 'Nadia Mansour'],
                'starRating' => 5,
                'comment' => 'Freshly roasted Ethiopian beans and friendly baristas who explain the tasting notes.',
                'updateTime' => now()->subDays(4)->toIso8601String(),
                'reviewReply' => [
                    'comment' => 'Thank you Nadia! Our new washed Sidamo lot arrives next week.',
                    'reviewReplyState' => 'PENDING',
                ],
            ],
            'rev-104' => [
                'name' => "$location/reviews/rev-104",
                'reviewer' => ['displayName' => 'Karim Tarek'],
                'starRating' => 3,
                'comment' => 'Coffee is great, though my takeaway order took about 12 minutes during the weekend rush.',
                'updateTime' => now()->subDays(6)->toIso8601String(),
                'reviewReply' => [
                    'comment' => 'Sorry for the wait Karim — visit our website for a coupon code.',
                    'reviewReplyState' => 'REJECTED',
                    'policyViolation' => 'PROMOTIONAL_CONTENT',
                ],
            ],
            'rev-105' => [
                'name' => "$location/reviews/rev-105",
                'reviewer' => ['displayName' => 'Youssef Adel'],
                'starRating' => 5,
                'updateTime' => now()->subDays(9)->toIso8601String(),
            ],
        ]);
    }

    private function postStore(Location $l): array
    {
        return Cache::remember("demo:posts:{$l->name}", now()->addDays(7), fn () => [
            'live-1' => [
                'name' => "{$l->account_name}/{$l->name}/localPosts/live-1",
                'topicType' => 'STANDARD',
                'state' => 'LIVE',
                'summary' => 'Our seasonal Ethiopian Yirgacheffe single-origin roast is now pouring at the brew bar — bright jasmine, peach, and bergamot notes.',
                'createTime' => now()->subDays(2)->toIso8601String(),
                'callToAction' => ['actionType' => 'LEARN_MORE', 'url' => 'https://nileroast.example/menu'],
                'searchUrl' => 'https://www.google.com/maps',
            ],
            'live-2' => [
                'name' => "{$l->account_name}/{$l->name}/localPosts/live-2",
                'topicType' => 'OFFER',
                'state' => 'LIVE',
                'event' => ['title' => '20% Off Morning Pour-Over'],
                'offer' => ['couponCode' => 'MORNING20'],
                'summary' => 'Start your weekday right — enjoy 20% off any hand-brewed V60 or Chemex before 10:30 AM.',
                'createTime' => now()->subDays(5)->toIso8601String(),
                'searchUrl' => 'https://www.google.com/maps',
            ],
            'live-3' => [
                'name' => "{$l->account_name}/{$l->name}/localPosts/live-3",
                'topicType' => 'EVENT',
                'state' => 'LIVE',
                'event' => ['title' => 'Friday Cupping & Tasting Session'],
                'summary' => 'Join our head roaster this Friday at 4 PM to taste four new micro-lots side by side. Free entry, limited seats.',
                'createTime' => now()->subDays(8)->toIso8601String(),
                'callToAction' => ['actionType' => 'BOOK', 'url' => 'https://nileroast.example/roastery-tour'],
                'searchUrl' => 'https://www.google.com/maps',
            ],
        ]);
    }
}
