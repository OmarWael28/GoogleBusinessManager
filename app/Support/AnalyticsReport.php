<?php
namespace App\Support;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/** Google Analytics 4 (GA4) Data API v1beta report builder and response parser. */
class AnalyticsReport
{
    /** Earliest date supported by the GA4 Data API. */
    public const MIN_DATE = '2015-08-14';

    public const PRESETS = [
        '7' => 'Last 7 days',
        '30' => 'Last 30 days',
        '90' => 'Last 90 days',
        '180' => 'Last 6 months',
        '365' => 'Last 12 months',
    ];

    /** @return array{start: CarbonImmutable, end: CarbonImmutable, preset: string} */
    public static function defaultDateRange(?CarbonImmutable $today = null, string $preset = '30'): array
    {
        $today = ($today ?? CarbonImmutable::today())->startOfDay();
        $days = array_key_exists($preset, self::PRESETS) ? (int) $preset : 30;
        $end = $today->subDay();
        $min = CarbonImmutable::parse(self::MIN_DATE);
        $start = $end->subDays($days - 1);
        if ($start->lt($min)) {
            $start = $min;
        }

        return ['start' => $start, 'end' => $end, 'preset' => (string) $days];
    }

    /**
     * Builds the 5-report batch payload (max allowed per GA4 batchRunReports call):
     * 0: Overview KPIs, 1: Daily trend, 2: Channels, 3: Top pages, 4: Devices.
     *
     * @return list<array<string, mixed>>
     */
    public static function buildBatchRequests(CarbonInterface $start, CarbonInterface $end): array
    {
        $dateRanges = [['startDate' => $start->toDateString(), 'endDate' => $end->toDateString()]];

        return [
            [
                'dateRanges' => $dateRanges,
                'metrics' => [
                    ['name' => 'activeUsers'],
                    ['name' => 'newUsers'],
                    ['name' => 'sessions'],
                    ['name' => 'screenPageViews'],
                    ['name' => 'engagementRate'],
                    ['name' => 'averageSessionDuration'],
                    ['name' => 'keyEvents'],
                ],
            ],
            [
                'dateRanges' => $dateRanges,
                'dimensions' => [['name' => 'date']],
                'metrics' => [
                    ['name' => 'activeUsers'],
                    ['name' => 'sessions'],
                    ['name' => 'screenPageViews'],
                    ['name' => 'keyEvents'],
                ],
                'orderBys' => [['dimension' => ['dimensionName' => 'date'], 'desc' => true]],
                'limit' => 400,
            ],
            [
                'dateRanges' => $dateRanges,
                'dimensions' => [['name' => 'sessionDefaultChannelGroup']],
                'metrics' => [
                    ['name' => 'sessions'],
                    ['name' => 'activeUsers'],
                    ['name' => 'engagementRate'],
                    ['name' => 'keyEvents'],
                ],
                'orderBys' => [['metric' => ['metricName' => 'sessions'], 'desc' => true]],
                'limit' => 15,
            ],
            [
                'dateRanges' => $dateRanges,
                'dimensions' => [['name' => 'pagePath']],
                'metrics' => [
                    ['name' => 'screenPageViews'],
                    ['name' => 'activeUsers'],
                    ['name' => 'engagementRate'],
                ],
                'orderBys' => [['metric' => ['metricName' => 'screenPageViews'], 'desc' => true]],
                'limit' => 20,
            ],
            [
                'dateRanges' => $dateRanges,
                'dimensions' => [['name' => 'deviceCategory']],
                'metrics' => [
                    ['name' => 'activeUsers'],
                    ['name' => 'sessions'],
                ],
                'orderBys' => [['metric' => ['metricName' => 'activeUsers'], 'desc' => true]],
                'limit' => 10,
            ],
        ];
    }

    /**
     * Parses the batchRunReports response corresponding to buildBatchRequests().
     *
     * @return array<string, mixed>
     */
    public static function parseBatchResponse(array $response): array
    {
        $reports = $response['reports'] ?? [];

        // 0: Overview KPIs
        $overviewRow = $reports[0]['rows'][0]['metricValues'] ?? [];
        $engagementRate = self::floatVal($overviewRow, 4);
        $avgDuration = self::floatVal($overviewRow, 5);
        $overview = [
            'activeUsers' => self::intVal($overviewRow, 0),
            'newUsers' => self::intVal($overviewRow, 1),
            'sessions' => self::intVal($overviewRow, 2),
            'pageViews' => self::intVal($overviewRow, 3),
            'engagementRate' => round($engagementRate * 100, 1),
            'avgSessionSeconds' => $avgDuration,
            'avgSessionFormatted' => self::formatDuration($avgDuration),
            'keyEvents' => self::intVal($overviewRow, 6),
        ];

        // 1: Daily trend
        $days = [];
        $maxDailyUsers = 1;
        foreach ($reports[1]['rows'] ?? [] as $row) {
            $rawDate = (string) ($row['dimensionValues'][0]['value'] ?? '');
            $date = preg_match('/^(\d{4})(\d{2})(\d{2})$/', $rawDate, $m) ? "{$m[1]}-{$m[2]}-{$m[3]}" : $rawDate;
            $mv = $row['metricValues'] ?? [];
            $users = self::intVal($mv, 0);
            $maxDailyUsers = max($maxDailyUsers, $users);
            $days[] = [
                'date' => $date,
                'activeUsers' => $users,
                'sessions' => self::intVal($mv, 1),
                'pageViews' => self::intVal($mv, 2),
                'keyEvents' => self::intVal($mv, 3),
            ];
        }

        // 2: Traffic channels
        $channels = [];
        $totalChannelSessions = 0;
        foreach ($reports[2]['rows'] ?? [] as $row) {
            $mv = $row['metricValues'] ?? [];
            $sessions = self::intVal($mv, 0);
            $totalChannelSessions += $sessions;
            $channels[] = [
                'name' => (string) ($row['dimensionValues'][0]['value'] ?? '(not set)'),
                'sessions' => $sessions,
                'activeUsers' => self::intVal($mv, 1),
                'engagementRate' => round(self::floatVal($mv, 2) * 100, 1),
                'keyEvents' => self::intVal($mv, 3),
            ];
        }

        // 3: Top pages
        $pages = [];
        $maxPageViews = 1;
        foreach ($reports[3]['rows'] ?? [] as $row) {
            $mv = $row['metricValues'] ?? [];
            $views = self::intVal($mv, 0);
            $maxPageViews = max($maxPageViews, $views);
            $pages[] = [
                'path' => (string) ($row['dimensionValues'][0]['value'] ?? '/'),
                'pageViews' => $views,
                'activeUsers' => self::intVal($mv, 1),
                'engagementRate' => round(self::floatVal($mv, 2) * 100, 1),
            ];
        }

        // 4: Devices
        $devices = [];
        $totalDeviceUsers = 0;
        foreach ($reports[4]['rows'] ?? [] as $row) {
            $mv = $row['metricValues'] ?? [];
            $users = self::intVal($mv, 0);
            $totalDeviceUsers += $users;
            $devices[] = [
                'category' => ucfirst(strtolower((string) ($row['dimensionValues'][0]['value'] ?? 'Other'))),
                'activeUsers' => $users,
                'sessions' => self::intVal($mv, 1),
            ];
        }

        return [
            'overview' => $overview,
            'days' => $days,
            'maxDailyUsers' => $maxDailyUsers,
            'channels' => $channels,
            'totalChannelSessions' => max(1, $totalChannelSessions),
            'pages' => $pages,
            'maxPageViews' => $maxPageViews,
            'devices' => $devices,
            'totalDeviceUsers' => max(1, $totalDeviceUsers),
        ];
    }

    public static function parseRealtime(array $response): int
    {
        $total = 0;
        foreach ($response['rows'] ?? [] as $row) {
            $total += self::intVal($row['metricValues'] ?? [], 0);
        }

        return $total;
    }

    public static function formatDuration(float $seconds): string
    {
        $total = max(0, (int) round($seconds));
        if ($total < 60) {
            return "{$total}s";
        }
        $hours = intdiv($total, 3600);
        $minutes = intdiv($total % 3600, 60);
        $secs = $total % 60;

        return $hours > 0
            ? sprintf('%dh %02dm', $hours, $minutes)
            : sprintf('%dm %02ds', $minutes, $secs);
    }

    private static function intVal(array $metrics, int $index): int
    {
        return max(0, (int) round((float) ($metrics[$index]['value'] ?? 0)));
    }

    private static function floatVal(array $metrics, int $index): float
    {
        return max(0.0, (float) ($metrics[$index]['value'] ?? 0.0));
    }
}
