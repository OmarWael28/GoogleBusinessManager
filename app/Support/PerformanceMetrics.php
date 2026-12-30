<?php
namespace App\Support;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/** Active Google Business Profile Performance API v1 metrics, date/month helpers, and response parsers. */
class PerformanceMetrics
{
    public const RETENTION_MONTHS = 18;

    public const PRESETS = [
        '7' => 'Last 7 days',
        '30' => 'Last 30 days',
        '90' => 'Last 90 days',
        '180' => 'Last 6 months',
        '365' => 'Last 12 months',
    ];

    /** Active DailyMetric enum values supported by businessprofileperformance.googleapis.com/v1. */
    public const METRICS = [
        'BUSINESS_IMPRESSIONS_DESKTOP_SEARCH' => ['label' => 'Search (Desktop)', 'group' => 'impressions'],
        'BUSINESS_IMPRESSIONS_MOBILE_SEARCH' => ['label' => 'Search (Mobile)', 'group' => 'impressions'],
        'BUSINESS_IMPRESSIONS_DESKTOP_MAPS' => ['label' => 'Maps (Desktop)', 'group' => 'impressions'],
        'BUSINESS_IMPRESSIONS_MOBILE_MAPS' => ['label' => 'Maps (Mobile)', 'group' => 'impressions'],
        'WEBSITE_CLICKS' => ['label' => 'Website clicks', 'group' => 'actions'],
        'CALL_CLICKS' => ['label' => 'Calls', 'group' => 'actions'],
        'BUSINESS_DIRECTION_REQUESTS' => ['label' => 'Direction requests', 'group' => 'actions'],
        'MESSAGING_CLICKS' => ['label' => 'Messaging clicks', 'group' => 'actions'],
        'BUSINESS_BOOKINGS' => ['label' => 'Bookings', 'group' => 'actions'],
    ];

    /** @return list<string> */
    public static function allMetricNames(): array
    {
        return array_keys(self::METRICS);
    }

    public static function minDate(?CarbonImmutable $today = null): CarbonImmutable
    {
        return ($today ?? CarbonImmutable::today())->startOfDay()->subMonthsNoOverflow(self::RETENTION_MONTHS);
    }

    public static function minMonth(?CarbonImmutable $today = null): CarbonImmutable
    {
        return ($today ?? CarbonImmutable::today())->startOfMonth()->subMonthsNoOverflow(self::RETENTION_MONTHS);
    }

    /** @return array{start: CarbonImmutable, end: CarbonImmutable, preset: string} */
    public static function defaultDateRange(?CarbonImmutable $today = null, string $preset = '30'): array
    {
        $today = ($today ?? CarbonImmutable::today())->startOfDay();
        $days = array_key_exists($preset, self::PRESETS) ? (int) $preset : 30;
        $end = $today->subDay();
        $min = self::minDate($today);
        $start = $end->subDays($days - 1);
        if ($start->lt($min)) {
            $start = $min;
        }

        return ['start' => $start, 'end' => $end, 'preset' => (string) $days];
    }

    /** @return array{start: CarbonImmutable, end: CarbonImmutable} */
    public static function defaultMonthRange(?CarbonImmutable $today = null): array
    {
        $today = ($today ?? CarbonImmutable::today())->startOfMonth();
        $end = $today->subMonthNoOverflow();
        $min = self::minMonth($today);
        $start = $end->subMonthsNoOverflow(2);
        if ($start->lt($min)) {
            $start = $min;
        }

        return ['start' => $start, 'end' => $end];
    }

    /**
     * Parses fetchMultiDailyMetricsTimeSeries into totals, channel breakdowns, and daily rows (newest first).
     *
     * @return array{
     *   totals: array<string, int>,
     *   summary: array<string, int>,
     *   days: list<array<string, mixed>>,
     *   maxDailyImpressions: int,
     *   maxDailyActions: int,
     * }
     */
    public static function summarizeDaily(array $response, CarbonInterface $start, CarbonInterface $end): array
    {
        $totals = array_fill_keys(array_keys(self::METRICS), 0);
        $byDate = [];

        $cursor = CarbonImmutable::instance($start)->startOfDay();
        $last = CarbonImmutable::instance($end)->startOfDay();
        while ($cursor->lte($last)) {
            $byDate[$cursor->toDateString()] = array_fill_keys(array_keys(self::METRICS), 0);
            $cursor = $cursor->addDay();
        }

        foreach ($response['multiDailyMetricTimeSeries'] ?? [] as $block) {
            foreach ($block['dailyMetricTimeSeries'] ?? [] as $series) {
                $metric = $series['dailyMetric'] ?? null;
                if (! is_string($metric) || ! array_key_exists($metric, $totals)) {
                    continue;
                }
                foreach ($series['timeSeries']['datedValues'] ?? [] as $point) {
                    $d = $point['date'] ?? null;
                    if (! is_array($d) || ! isset($d['year'], $d['month'], $d['day'])) {
                        continue;
                    }
                    $y = (int) $d['year'];
                    $m = (int) $d['month'];
                    $day = (int) $d['day'];
                    if (! checkdate($m, $day, $y)) {
                        continue;
                    }
                    $dateKey = sprintf('%04d-%02d-%02d', $y, $m, $day);
                    $val = max(0, (int) ($point['value'] ?? 0));
                    $totals[$metric] += $val;
                    if (! isset($byDate[$dateKey])) {
                        $byDate[$dateKey] = array_fill_keys(array_keys(self::METRICS), 0);
                    }
                    $byDate[$dateKey][$metric] += $val;
                }
            }
        }

        krsort($byDate);

        $days = [];
        $maxImpressions = 1;
        $maxActions = 1;
        foreach ($byDate as $date => $m) {
            $impressions = $m['BUSINESS_IMPRESSIONS_DESKTOP_SEARCH']
                + $m['BUSINESS_IMPRESSIONS_MOBILE_SEARCH']
                + $m['BUSINESS_IMPRESSIONS_DESKTOP_MAPS']
                + $m['BUSINESS_IMPRESSIONS_MOBILE_MAPS'];
            $actions = $m['WEBSITE_CLICKS']
                + $m['CALL_CLICKS']
                + $m['BUSINESS_DIRECTION_REQUESTS']
                + $m['MESSAGING_CLICKS']
                + $m['BUSINESS_BOOKINGS'];
            $maxImpressions = max($maxImpressions, $impressions);
            $maxActions = max($maxActions, $actions);
            $days[] = [
                'date' => $date,
                'impressions' => $impressions,
                'website' => $m['WEBSITE_CLICKS'],
                'calls' => $m['CALL_CLICKS'],
                'directions' => $m['BUSINESS_DIRECTION_REQUESTS'],
                'messaging' => $m['MESSAGING_CLICKS'],
                'bookings' => $m['BUSINESS_BOOKINGS'],
                'actions' => $actions,
            ];
        }

        $searchImpressions = $totals['BUSINESS_IMPRESSIONS_DESKTOP_SEARCH'] + $totals['BUSINESS_IMPRESSIONS_MOBILE_SEARCH'];
        $mapsImpressions = $totals['BUSINESS_IMPRESSIONS_DESKTOP_MAPS'] + $totals['BUSINESS_IMPRESSIONS_MOBILE_MAPS'];
        $desktopImpressions = $totals['BUSINESS_IMPRESSIONS_DESKTOP_SEARCH'] + $totals['BUSINESS_IMPRESSIONS_DESKTOP_MAPS'];
        $mobileImpressions = $totals['BUSINESS_IMPRESSIONS_MOBILE_SEARCH'] + $totals['BUSINESS_IMPRESSIONS_MOBILE_MAPS'];
        $totalActions = $totals['WEBSITE_CLICKS']
            + $totals['CALL_CLICKS']
            + $totals['BUSINESS_DIRECTION_REQUESTS']
            + $totals['MESSAGING_CLICKS']
            + $totals['BUSINESS_BOOKINGS'];

        return [
            'totals' => $totals,
            'summary' => [
                'totalImpressions' => $searchImpressions + $mapsImpressions,
                'searchImpressions' => $searchImpressions,
                'mapsImpressions' => $mapsImpressions,
                'desktopImpressions' => $desktopImpressions,
                'mobileImpressions' => $mobileImpressions,
                'totalActions' => $totalActions,
            ],
            'days' => $days,
            'maxDailyImpressions' => $maxImpressions,
            'maxDailyActions' => $maxActions,
        ];
    }

    /**
     * Parses searchkeywords.impressions.monthly.list into structured rows distinguishing exact counts vs. thresholds.
     *
     * @return list<array{keyword: string, value: ?int, threshold: ?int, display: string, isThreshold: bool}>
     */
    public static function parseKeywords(array $response): array
    {
        $items = [];
        foreach ($response['searchKeywordsCounts'] ?? [] as $row) {
            $keyword = isset($row['searchKeyword']) ? trim((string) $row['searchKeyword']) : '';
            if ($keyword === '') {
                continue;
            }
            $insights = $row['insightsValue'] ?? [];
            if (isset($insights['value']) && is_numeric($insights['value'])) {
                $val = max(0, (int) $insights['value']);
                $items[] = [
                    'keyword' => $keyword,
                    'value' => $val,
                    'threshold' => null,
                    'display' => number_format($val),
                    'isThreshold' => false,
                ];
            } elseif (isset($insights['threshold']) && is_numeric($insights['threshold'])) {
                $threshold = max(0, (int) $insights['threshold']);
                $items[] = [
                    'keyword' => $keyword,
                    'value' => null,
                    'threshold' => $threshold,
                    'display' => '< '.number_format($threshold),
                    'isThreshold' => true,
                ];
            } else {
                $items[] = [
                    'keyword' => $keyword,
                    'value' => 0,
                    'threshold' => null,
                    'display' => '0',
                    'isThreshold' => false,
                ];
            }
        }

        return $items;
    }

    /**
     * Filters parsed keywords case-insensitively while preserving Google's ranking order.
     *
     * @param  list<array{keyword: string, value: ?int, threshold: ?int, display: string, isThreshold: bool}>  $items
     * @return list<array{keyword: string, value: ?int, threshold: ?int, display: string, isThreshold: bool}>
     */
    public static function filterKeywords(array $items, string $query): array
    {
        $query = trim($query);
        if ($query === '') {
            return $items;
        }

        return array_values(array_filter(
            $items,
            fn (array $item) => mb_stripos($item['keyword'], $query) !== false,
        ));
    }
}
