@extends('layout')
@section('title', 'Performance · '.$location->title)
@section('content')
<div class="breadcrumb">
    <a href="{{ route('locations') }}">Locations</a>
    <span>/</span>
    <span>{{ $location->title }}</span>
</div>

<div class="page-head">
    <div>
        <h1>Performance: {{ $location->title }}</h1>
        <p class="page-sub">{{ $start->toDateString() }} to {{ $end->toDateString() }} · Daily profile impressions &amp; customer actions (2–3 day Google lag)</p>
    </div>
    <div class="page-actions">
        <a class="btn ghost btn-sm" href="{{ route('performance', [$location] + ($preset === 'custom' ? ['start' => $start->toDateString(), 'end' => $end->toDateString()] : ['preset' => $preset]) + ['refresh' => 1]) }}">Refresh</a>
    </div>
</div>

@include('partials.location-nav')

<div class="toolbar">
    <div class="segmented" aria-label="Date range presets">
        @foreach ($presets as $days => $label)
            <a href="{{ route('performance', [$location, 'preset' => $days]) }}" @if ($preset === (string) $days) aria-current="true" @endif>{{ $days }}d</a>
        @endforeach
    </div>
    <form class="filter-form" method="get" action="{{ route('performance', $location) }}">
        <label>Start
            <input type="date" name="start" value="{{ $start->toDateString() }}" min="{{ $minDate }}" max="{{ $maxDate }}" required>
        </label>
        <label>End
            <input type="date" name="end" value="{{ $end->toDateString() }}" min="{{ $minDate }}" max="{{ $maxDate }}" required>
        </label>
        <button class="btn-sm">Apply</button>
    </form>
</div>

@php
    $summary = $report['summary'];
    $totals = $report['totals'];
    $totalViews = max(1, $summary['totalImpressions']);
    $dayCount = max(1, count($report['days']));
    $searchPct = $summary['totalImpressions'] ? round($summary['searchImpressions'] * 100 / $totalViews) : 0;
    $mapsPct = $summary['totalImpressions'] ? (100 - $searchPct) : 0;
    $mobilePct = $summary['totalImpressions'] ? round($summary['mobileImpressions'] * 100 / $totalViews) : 0;
    $desktopPct = $summary['totalImpressions'] ? (100 - $mobilePct) : 0;
    $chartPoints = array_map(fn ($d) => [
        'label' => $d['date'],
        'primary' => $d['impressions'],
        'secondary' => $d['actions'],
    ], $report['days']);
@endphp

<div class="kpi-grid">
    <div class="kpi">
        <div class="kpi-label">Profile views</div>
        <div class="kpi-value">{{ number_format($summary['totalImpressions']) }}</div>
        <div class="kpi-sub">{{ number_format((int) round($summary['totalImpressions'] / $dayCount)) }} / day avg</div>
    </div>
    <div class="kpi">
        <div class="kpi-label">Customer actions</div>
        <div class="kpi-value">{{ number_format($summary['totalActions']) }}</div>
        <div class="kpi-sub">{{ $summary['totalImpressions'] ? round($summary['totalActions'] * 100 / $totalViews, 1) : 0 }}% interaction rate</div>
    </div>
    <div class="kpi">
        <div class="kpi-label">Website clicks</div>
        <div class="kpi-value">{{ number_format($totals['WEBSITE_CLICKS']) }}</div>
        <div class="kpi-sub">Profile link taps</div>
    </div>
    <div class="kpi">
        <div class="kpi-label">Direction requests</div>
        <div class="kpi-value">{{ number_format($totals['BUSINESS_DIRECTION_REQUESTS']) }}</div>
        <div class="kpi-sub">Maps navigation</div>
    </div>
    <div class="kpi">
        <div class="kpi-label">Calls</div>
        <div class="kpi-value">{{ number_format($totals['CALL_CLICKS']) }}</div>
        <div class="kpi-sub">Phone taps</div>
    </div>
    <div class="kpi">
        <div class="kpi-label">Messages &amp; bookings</div>
        <div class="kpi-value">{{ number_format($totals['MESSAGING_CLICKS'] + $totals['BUSINESS_BOOKINGS']) }}</div>
        <div class="kpi-sub">{{ number_format($totals['MESSAGING_CLICKS']) }} msg · {{ number_format($totals['BUSINESS_BOOKINGS']) }} book</div>
    </div>
</div>

<section class="panel" style="margin-bottom:1rem">
    <div class="panel-head">
        <h2 class="panel-title">Daily Trend</h2>
        <div class="chart-legend">
            <span class="legend-item"><span class="legend-swatch"></span>Profile views</span>
            <span class="legend-item"><span class="legend-swatch secondary"></span>Customer actions</span>
        </div>
    </div>
    <div class="panel-body">
        @include('partials.line-chart', [
            'title' => 'Daily profile views and customer actions',
            'points' => $chartPoints,
            'primaryLabel' => 'Views',
            'secondaryLabel' => 'Actions',
        ])
    </div>
</section>

<div class="grid-2">
    <section class="panel">
        <div class="panel-head">
            <h2 class="panel-title">Discovery Platform</h2>
            <span class="muted tnum">{{ number_format($summary['totalImpressions']) }} views</span>
        </div>
        <div class="panel-body">
            <div class="stack-bar" aria-hidden="true">
                <div class="stack-seg c1" style="width:{{ $searchPct }}%"></div>
                <div class="stack-seg c2" style="width:{{ $mapsPct }}%"></div>
            </div>
            <div class="meter-list">
                <div class="meter-row">
                    <div class="meter-top">
                        <span class="meter-name"><span class="dot" style="color:var(--accent)"></span>Google Search</span>
                        <span class="meter-val">{{ number_format($summary['searchImpressions']) }} ({{ $searchPct }}%)</span>
                    </div>
                    <span class="meter-meta">{{ number_format($totals['BUSINESS_IMPRESSIONS_MOBILE_SEARCH']) }} mobile · {{ number_format($totals['BUSINESS_IMPRESSIONS_DESKTOP_SEARCH']) }} desktop</span>
                </div>
                <div class="meter-row">
                    <div class="meter-top">
                        <span class="meter-name"><span class="dot" style="color:var(--ink-2)"></span>Google Maps</span>
                        <span class="meter-val">{{ number_format($summary['mapsImpressions']) }} ({{ $mapsPct }}%)</span>
                    </div>
                    <span class="meter-meta">{{ number_format($totals['BUSINESS_IMPRESSIONS_MOBILE_MAPS']) }} mobile · {{ number_format($totals['BUSINESS_IMPRESSIONS_DESKTOP_MAPS']) }} desktop</span>
                </div>
            </div>
        </div>
    </section>

    <section class="panel">
        <div class="panel-head">
            <h2 class="panel-title">Device Breakdown</h2>
            <span class="muted tnum">Mobile vs. Desktop</span>
        </div>
        <div class="panel-body">
            <div class="stack-bar" aria-hidden="true">
                <div class="stack-seg c1" style="width:{{ $mobilePct }}%"></div>
                <div class="stack-seg c2" style="width:{{ $desktopPct }}%"></div>
            </div>
            <div class="meter-list">
                <div class="meter-row">
                    <div class="meter-top">
                        <span class="meter-name"><span class="dot" style="color:var(--accent)"></span>Mobile</span>
                        <span class="meter-val">{{ number_format($summary['mobileImpressions']) }} ({{ $mobilePct }}%)</span>
                    </div>
                    <span class="meter-meta">{{ number_format($totals['BUSINESS_IMPRESSIONS_MOBILE_SEARCH']) }} Search · {{ number_format($totals['BUSINESS_IMPRESSIONS_MOBILE_MAPS']) }} Maps</span>
                </div>
                <div class="meter-row">
                    <div class="meter-top">
                        <span class="meter-name"><span class="dot" style="color:var(--ink-2)"></span>Desktop</span>
                        <span class="meter-val">{{ number_format($summary['desktopImpressions']) }} ({{ $desktopPct }}%)</span>
                    </div>
                    <span class="meter-meta">{{ number_format($totals['BUSINESS_IMPRESSIONS_DESKTOP_SEARCH']) }} Search · {{ number_format($totals['BUSINESS_IMPRESSIONS_DESKTOP_MAPS']) }} Maps</span>
                </div>
            </div>
        </div>
    </section>
</div>

<section class="panel">
    <div class="panel-head">
        <h2 class="panel-title">Daily Breakdown</h2>
        <span class="muted tnum">{{ count($report['days']) }} day(s)</span>
    </div>
    <div class="table-wrap">
        @if (empty($report['days']))
            <div class="empty-state">No daily metrics returned for this date range.</div>
        @else
            <table>
                <thead>
                    <tr>
                        <th>Date</th>
                        <th class="num">Views</th>
                        <th class="bar-cell">Volume</th>
                        <th class="num">Website</th>
                        <th class="num">Directions</th>
                        <th class="num">Calls</th>
                        <th class="num">Messages</th>
                        <th class="num">Bookings</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($report['days'] as $day)
                        <tr>
                            <td class="mono">{{ $day['date'] }}</td>
                            <td class="num"><strong>{{ number_format($day['impressions']) }}</strong></td>
                            <td class="bar-cell">
                                <div class="track"><div class="fill" style="width:{{ round($day['impressions'] * 100 / $report['maxDailyImpressions']) }}%"></div></div>
                            </td>
                            <td class="num">{{ number_format($day['website']) }}</td>
                            <td class="num">{{ number_format($day['directions']) }}</td>
                            <td class="num">{{ number_format($day['calls']) }}</td>
                            <td class="num">{{ number_format($day['messaging']) }}</td>
                            <td class="num">{{ number_format($day['bookings']) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </div>
</section>
@endsection
