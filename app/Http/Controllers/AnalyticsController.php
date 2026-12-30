<?php
namespace App\Http\Controllers;

use App\Contracts\AnalyticsProvider;
use App\Exceptions\ReconnectRequired;
use App\Models\AnalyticsProperty;
use App\Models\GoogleConnection;
use App\Models\Location;
use App\Support\AnalyticsReport;
use App\Support\GoogleError;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class AnalyticsController
{
    private const CACHE_MINUTES = 15;
    private const REALTIME_CACHE_MINUTES = 1;

    public function __construct(protected AnalyticsProvider $analytics) {}

    protected function connection(Request $r): GoogleConnection
    {
        $c = $r->user()->connection ?? throw new ReconnectRequired('Connect Google first.');
        if (! $c->hasAnalyticsAccess()) {
            throw new ReconnectRequired('Google Analytics permission is not granted yet. Reconnect Google in Settings to enable it.');
        }

        return $c;
    }

    protected function guard(Request $r, callable $action)
    {
        try {
            return $action();
        } catch (RequestException|ConnectionException|LockTimeoutException|ReconnectRequired $e) {
            $back = $r->isMethod('get') ? redirect()->route('analytics') : back()->withInput();

            return $back->with('error', $this->report($e));
        }
    }

    protected function report(\Throwable $e): string
    {
        logger()->warning('Google Analytics API failed', [
            'type' => $e::class,
            'status' => $e instanceof RequestException ? $e->response->status() : null,
        ]);

        return GoogleError::message($e);
    }

    public function index(Request $r)
    {
        return view('analytics', [
            'properties' => AnalyticsProperty::where('user_id', $r->user()->id)
                ->whereNull('removed_at')
                ->orderBy('account_title')
                ->orderBy('title')
                ->get(),
            'authorized' => (bool) $r->user()->connection?->hasAnalyticsAccess(),
        ]);
    }

    public function sync(Request $r)
    {
        return $this->guard($r, function () use ($r) {
            $c = $this->connection($r);
            $rows = [];
            foreach ($this->analytics->accountSummaries($c) as $account) {
                $accountName = $account['account'] ?? ($account['name'] ?? '');
                $accountTitle = $account['displayName'] ?? $accountName;
                foreach ($account['propertySummaries'] ?? [] as $prop) {
                    if (empty($prop['property'])) {
                        continue;
                    }
                    $rows[$prop['property']] = [
                        'account_name' => $accountName,
                        'account_title' => $accountTitle,
                        'title' => $prop['displayName'] ?? $prop['property'],
                        'property_type' => $prop['propertyType'] ?? null,
                        'removed_at' => null,
                    ];
                }
            }
            DB::transaction(function () use ($r, $rows) {
                $id = $r->user()->id;
                AnalyticsProperty::where('user_id', $id)
                    ->whereNull('removed_at')
                    ->whereNotIn('name', array_keys($rows))
                    ->update(['removed_at' => now()]);
                foreach ($rows as $name => $data) {
                    AnalyticsProperty::updateOrCreate(['user_id' => $id, 'name' => $name], $data);
                }
            });

            return redirect()->route('analytics')->with('status', count($rows)
                ? 'Loaded '.count($rows).' Google Analytics property(ies).'
                : 'Google returned no Analytics 4 properties for this account.');
        });
    }

    public function show(Request $r, AnalyticsProperty $property)
    {
        $today = CarbonImmutable::today();
        $minDate = AnalyticsReport::MIN_DATE;
        $maxDate = $today->toDateString();

        if ($r->filled('start') || $r->filled('end')) {
            $validator = Validator::make($r->query(), [
                'start' => ['required', 'date', 'after_or_equal:'.$minDate, 'before_or_equal:'.$maxDate],
                'end' => ['required', 'date', 'after_or_equal:start', 'before_or_equal:'.$maxDate],
            ], [
                'start.after_or_equal' => 'GA4 data is available starting from '.$minDate.'.',
                'end.after_or_equal' => 'The end date must be on or after the start date.',
            ]);
            if ($validator->fails()) {
                return redirect()->route('analytics.show', $property)->withErrors($validator);
            }
            $start = CarbonImmutable::parse((string) $r->query('start'))->startOfDay();
            $end = CarbonImmutable::parse((string) $r->query('end'))->startOfDay();
            $preset = 'custom';
        } else {
            $range = AnalyticsReport::defaultDateRange($today, (string) $r->query('preset', '30'));
            $start = $range['start'];
            $end = $range['end'];
            $preset = $range['preset'];
        }

        return $this->guard($r, function () use ($r, $property, $start, $end, $preset, $minDate, $maxDate) {
            $c = $this->connection($r);
            $refresh = $r->boolean('refresh');
            $cacheKey = "ga4:batch:{$r->user()->id}:{$property->id}:{$start->toDateString()}:{$end->toDateString()}";
            if ($refresh) {
                Cache::forget($cacheKey);
            }

            $raw = Cache::remember(
                $cacheKey,
                now()->addMinutes(self::CACHE_MINUTES),
                fn () => $this->analytics->batchReport($c, $property->name, AnalyticsReport::buildBatchRequests($start, $end)),
            );

            $realtime = null;
            $rtKey = "ga4:rt:{$r->user()->id}:{$property->id}";
            if ($refresh) {
                Cache::forget($rtKey);
            }
            try {
                $rtRaw = Cache::remember(
                    $rtKey,
                    now()->addMinutes(self::REALTIME_CACHE_MINUTES),
                    fn () => $this->analytics->realtime($c, $property->name),
                );
                $realtime = AnalyticsReport::parseRealtime($rtRaw);
            } catch (RequestException|ConnectionException|LockTimeoutException $e) {
                $this->report($e);
            }

            return view('analytics-show', [
                'property' => $property,
                'report' => AnalyticsReport::parseBatchResponse($raw),
                'realtime' => $realtime,
                'start' => $start,
                'end' => $end,
                'preset' => $preset,
                'presets' => AnalyticsReport::PRESETS,
                'minDate' => $minDate,
                'maxDate' => $maxDate,
            ]);
        });
    }

    public function linkLocation(Request $r, Location $location)
    {
        $v = $r->validate(['analytics_property_id' => 'nullable|integer']);
        $propertyId = $v['analytics_property_id'] ?? null;
        if ($propertyId !== null) {
            $owned = AnalyticsProperty::where('user_id', $r->user()->id)
                ->whereNull('removed_at')
                ->whereKey($propertyId)
                ->exists();
            abort_unless($owned, 404);
        }
        $location->update(['analytics_property_id' => $propertyId]);

        return back()->with('status', $propertyId
            ? "Linked Google Analytics property to {$location->title}."
            : "Unlinked Google Analytics property from {$location->title}.");
    }
}
