<?php
namespace App\Http\Controllers;

use App\Models\Location;
use App\Support\PerformanceMetrics;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Validator;

class PerformanceController extends BusinessController
{
    private const CACHE_MINUTES = 15;
    private const MAX_SEARCH_PAGES = 5;

    public function metrics(Request $r, Location $location)
    {
        $today = CarbonImmutable::today();
        $minDate = PerformanceMetrics::minDate($today);
        $maxDate = $today;

        if ($r->filled('start') || $r->filled('end')) {
            $validator = Validator::make($r->query(), [
                'start' => ['required', 'date', 'after_or_equal:'.$minDate->toDateString(), 'before_or_equal:'.$maxDate->toDateString()],
                'end' => ['required', 'date', 'after_or_equal:start', 'before_or_equal:'.$maxDate->toDateString()],
            ], [
                'start.after_or_equal' => 'Google retains performance data for up to '.PerformanceMetrics::RETENTION_MONTHS.' months (earliest: '.$minDate->toDateString().').',
                'end.after_or_equal' => 'The end date must be on or after the start date.',
            ]);
            if ($validator->fails()) {
                return redirect()->route('performance', $location)->withErrors($validator);
            }
            $start = CarbonImmutable::parse((string) $r->query('start'))->startOfDay();
            $end = CarbonImmutable::parse((string) $r->query('end'))->startOfDay();
            $preset = 'custom';
        } else {
            $range = PerformanceMetrics::defaultDateRange($today, (string) $r->query('preset', '30'));
            $start = $range['start'];
            $end = $range['end'];
            $preset = $range['preset'];
        }

        return $this->guard($r, function () use ($r, $location, $start, $end, $preset, $minDate, $maxDate) {
            $c = $this->connection($r);
            $cacheKey = "perf:daily:{$r->user()->id}:{$location->id}:{$start->toDateString()}:{$end->toDateString()}";
            if ($r->boolean('refresh')) {
                Cache::forget($cacheKey);
            }

            $raw = Cache::remember(
                $cacheKey,
                now()->addMinutes(self::CACHE_MINUTES),
                fn () => $this->google->dailyMetrics($c, $location->name, PerformanceMetrics::allMetricNames(), $start, $end),
            );

            return view('performance', [
                'location' => $location,
                'report' => PerformanceMetrics::summarizeDaily($raw, $start, $end),
                'start' => $start,
                'end' => $end,
                'preset' => $preset,
                'presets' => PerformanceMetrics::PRESETS,
                'minDate' => $minDate->toDateString(),
                'maxDate' => $maxDate->toDateString(),
            ]);
        });
    }

    public function keywords(Request $r, Location $location)
    {
        $today = CarbonImmutable::today();
        $minMonth = PerformanceMetrics::minMonth($today);
        $maxMonth = $today->startOfMonth();

        if ($r->filled('start_month') || $r->filled('end_month')) {
            $validator = Validator::make($r->query(), [
                'start_month' => ['required', 'date_format:Y-m'],
                'end_month' => ['required', 'date_format:Y-m'],
                'q' => ['nullable', 'string', 'max:100'],
            ]);
            $validator->after(function ($v) use ($r, $minMonth, $maxMonth) {
                if ($v->errors()->any()) {
                    return;
                }
                $s = CarbonImmutable::createFromFormat('Y-m', (string) $r->query('start_month'))->startOfMonth();
                $e = CarbonImmutable::createFromFormat('Y-m', (string) $r->query('end_month'))->startOfMonth();
                if ($s->lt($minMonth)) {
                    $v->errors()->add('start_month', 'Google retains keyword data for up to '.PerformanceMetrics::RETENTION_MONTHS.' months (earliest: '.$minMonth->format('Y-m').').');
                }
                if ($e->gt($maxMonth)) {
                    $v->errors()->add('end_month', 'The end month cannot be in the future.');
                }
                if ($e->lt($s)) {
                    $v->errors()->add('end_month', 'The end month must be the same as or after the start month.');
                }
            });
            if ($validator->fails()) {
                return redirect()->route('keywords', $location)->withErrors($validator);
            }
            $startMonth = CarbonImmutable::createFromFormat('Y-m', (string) $r->query('start_month'))->startOfMonth();
            $endMonth = CarbonImmutable::createFromFormat('Y-m', (string) $r->query('end_month'))->startOfMonth();
        } else {
            $validator = Validator::make($r->query(), ['q' => ['nullable', 'string', 'max:100']]);
            if ($validator->fails()) {
                return redirect()->route('keywords', $location)->withErrors($validator);
            }
            $range = PerformanceMetrics::defaultMonthRange($today);
            $startMonth = $range['start'];
            $endMonth = $range['end'];
        }

        $search = trim((string) $r->query('q', ''));
        $page = $r->query('page');
        $page = is_string($page) && $page !== '' ? $page : null;

        return $this->guard($r, function () use ($r, $location, $startMonth, $endMonth, $search, $page, $minMonth, $maxMonth) {
            $c = $this->connection($r);
            $refresh = $r->boolean('refresh');
            $rangeKey = $startMonth->format('Y-m').':'.$endMonth->format('Y-m');

            if ($search !== '') {
                $scanKey = "perf:kw-scan:{$r->user()->id}:{$location->id}:{$rangeKey}";
                if ($refresh) {
                    Cache::forget($scanKey);
                }
                $scan = Cache::remember($scanKey, now()->addMinutes(self::CACHE_MINUTES), function () use ($c, $location, $startMonth, $endMonth) {
                    $all = [];
                    $token = null;
                    $pages = 0;
                    do {
                        $data = $this->google->searchKeywords($c, $location->name, $startMonth, $endMonth, $token, 100);
                        $all = array_merge($all, PerformanceMetrics::parseKeywords($data));
                        $token = $data['nextPageToken'] ?? null;
                        $pages++;
                    } while ($token && $pages < self::MAX_SEARCH_PAGES);

                    return ['items' => $all, 'truncated' => (bool) $token, 'totalScanned' => count($all)];
                });

                $items = PerformanceMetrics::filterKeywords($scan['items'], $search);
                $nextPage = null;
                $truncated = $scan['truncated'];
                $totalScanned = $scan['totalScanned'];
            } else {
                $pageHash = hash('sha256', (string) $page);
                $cacheKey = "perf:kw:{$r->user()->id}:{$location->id}:{$rangeKey}:{$pageHash}";
                if ($refresh) {
                    Cache::forget($cacheKey);
                }
                $data = Cache::remember(
                    $cacheKey,
                    now()->addMinutes(self::CACHE_MINUTES),
                    fn () => $this->google->searchKeywords($c, $location->name, $startMonth, $endMonth, $page, 100),
                );
                $items = PerformanceMetrics::parseKeywords($data);
                $nextPage = $data['nextPageToken'] ?? null;
                $truncated = false;
                $totalScanned = count($items);
            }

            $maxImpressions = 1;
            foreach ($items as $item) {
                $maxImpressions = max($maxImpressions, $item['value'] ?? $item['threshold'] ?? 0);
            }

            return view('keywords', [
                'location' => $location,
                'items' => $items,
                'maxImpressions' => $maxImpressions,
                'startMonth' => $startMonth->format('Y-m'),
                'endMonth' => $endMonth->format('Y-m'),
                'minMonth' => $minMonth->format('Y-m'),
                'maxMonth' => $maxMonth->format('Y-m'),
                'search' => $search,
                'page' => $page,
                'nextPage' => $nextPage,
                'truncated' => $truncated,
                'totalScanned' => $totalScanned,
            ]);
        });
    }
}
