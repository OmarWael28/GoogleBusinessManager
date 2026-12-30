@extends('layout')
@section('title', 'Analytics · '.$property->title)
@section('content')
<div class="breadcrumb">
    <a href="{{ route('analytics') }}">Analytics</a>
    <span>/</span>
    <span>{{ $property->account_title }}</span>
</div>

<div class="page-head">
    <div>
        <h1>{{ $property->title }}</h1>
        <p class="page-sub">Property <span class="mono">{{ $property->propertyId() }}</span> · {{ $start->toDateString() }} to {{ $end->toDateString() }}</p>
    </div>
    <div class="page-actions">
        @if ($realtime !== null)
            <span class="badge ok"><span class="dot-pulse"></span>{{ number_format($realtime) }} Active now (30m)</span>
        @endif
        <a class="btn ghost btn-sm" href="{{ route('analytics.show', [$property] + ($preset === 'custom' ? ['start' => $start->toDateString(), 'end' => $end->toDateString()] : ['preset' => $preset]) + ['refresh' => 1]) }}">Refresh</a>
    </div>
</div>

<div class="toolbar">
    <div class="segmented" aria-label="Date range presets">
        @foreach ($presets as $days => $label)
            <a href="{{ route('analytics.show', [$property, 'preset' => $days]) }}" @if ($preset === (string) $days) aria-current="true" @endif>{{ $days }}d</a>
        @endforeach
    </div>
    <form class="filter-form" method="get" action="{{ route('analytics.show', $property) }}">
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
    $overview = $report['overview'];
    $chartPoints = array_map(fn ($d) => [
        'label' => $d['date'],
        'primary' => $d['activeUsers'],
        'secondary' => $d['sessions'],
    ], $report['days']);
@endphp

<div class="kpi-grid">
    <div class="kpi">
        <div class="kpi-label">Active users</div>
        <div class="kpi-value">{{ number_format($overview['activeUsers']) }}</div>
        <div class="kpi-sub">{{ number_format($overview['newUsers']) }} new users</div>
    </div>
    <div class="kpi">
        <div class="kpi-label">Sessions</div>
        <div class="kpi-value">{{ number_format($overview['sessions']) }}</div>
        <div class="kpi-sub">{{ $overview['activeUsers'] ? number_format($overview['sessions'] / $overview['activeUsers'], 2) : '0' }} / user</div>
    </div>
    <div class="kpi">
        <div class="kpi-label">Page views</div>
        <div class="kpi-value">{{ number_format($overview['pageViews']) }}</div>
        <div class="kpi-sub">{{ $overview['sessions'] ? number_format($overview['pageViews'] / $overview['sessions'], 2) : '0' }} / session</div>
    </div>
    <div class="kpi">
        <div class="kpi-label">Engagement rate</div>
        <div class="kpi-value">{{ $overview['engagementRate'] }}%</div>
        <div class="kpi-sub">Avg. {{ $overview['avgSessionFormatted'] }}</div>
    </div>
    <div class="kpi">
        <div class="kpi-label">Key events</div>
        <div class="kpi-value">{{ number_format($overview['keyEvents']) }}</div>
        <div class="kpi-sub">{{ $overview['sessions'] ? round($overview['keyEvents'] * 100 / $overview['sessions'], 2) : 0 }}% session conv.</div>
    </div>
</div>

<section class="panel" style="margin-bottom:1rem">
    <div class="panel-head">
        <h2 class="panel-title">Daily Traffic</h2>
        <div class="chart-legend">
            <span class="legend-item"><span class="legend-swatch"></span>Active users</span>
            <span class="legend-item"><span class="legend-swatch secondary"></span>Sessions</span>
        </div>
    </div>
    <div class="panel-body">
        @include('partials.line-chart', [
            'title' => 'Daily active users and sessions',
            'points' => $chartPoints,
            'primaryLabel' => 'Active users',
            'secondaryLabel' => 'Sessions',
        ])
    </div>
</section>

<div class="grid-2">
    <section class="panel">
        <div class="panel-head">
            <h2 class="panel-title">Acquisition Channels</h2>
            <span class="muted tnum">{{ number_format($overview['sessions']) }} sessions</span>
        </div>
        <div class="panel-body">
            @if (empty($report['channels']))
                <p class="muted" style="margin:0">No channel data for this range.</p>
            @else
                <div class="meter-list">
                    @foreach ($report['channels'] as $ch)
                        @php($pct = round($ch['sessions'] * 100 / $report['totalChannelSessions']))
                        <div class="meter-row">
                            <div class="meter-top">
                                <span class="meter-name">{{ $ch['name'] }}</span>
                                <span class="meter-val">{{ number_format($ch['sessions']) }} ({{ $pct }}%)</span>
                            </div>
                            <div class="track"><div class="fill" style="width:{{ $pct }}%"></div></div>
                            <span class="meter-meta">{{ number_format($ch['activeUsers']) }} users · {{ $ch['engagementRate'] }}% engaged · {{ number_format($ch['keyEvents']) }} key events</span>
                        </div>
                    @endforeach
                </div>
            @endif
        </div>
    </section>

    <section class="panel">
        <div class="panel-head">
            <h2 class="panel-title">Devices</h2>
            <span class="muted tnum">{{ number_format($overview['activeUsers']) }} users</span>
        </div>
        <div class="panel-body">
            @if (empty($report['devices']))
                <p class="muted" style="margin:0">No device data for this range.</p>
            @else
                <div class="stack-bar" aria-hidden="true">
                    @foreach ($report['devices'] as $idx => $dev)
                        <div class="stack-seg c{{ ($idx % 4) + 1 }}" style="width:{{ round($dev['activeUsers'] * 100 / $report['totalDeviceUsers']) }}%"></div>
                    @endforeach
                </div>
                <div class="meter-list">
                    @foreach ($report['devices'] as $dev)
                        @php($pct = round($dev['activeUsers'] * 100 / $report['totalDeviceUsers']))
                        <div class="meter-row">
                            <div class="meter-top">
                                <span class="meter-name">{{ $dev['category'] }}</span>
                                <span class="meter-val">{{ number_format($dev['activeUsers']) }} ({{ $pct }}%)</span>
                            </div>
                            <div class="track"><div class="fill neutral" style="width:{{ $pct }}%"></div></div>
                            <span class="meter-meta">{{ number_format($dev['sessions']) }} sessions</span>
                        </div>
                    @endforeach
                </div>
            @endif
        </div>
    </section>
</div>

<section class="panel" style="margin-bottom:1rem">
    <div class="panel-head">
        <h2 class="panel-title">Top Pages</h2>
        <span class="muted tnum">{{ count($report['pages']) }} path(s)</span>
    </div>
    <div class="table-wrap">
        @if (empty($report['pages']))
            <div class="empty-state">No page views recorded for this date range.</div>
        @else
            <table>
                <thead>
                    <tr>
                        <th>Page path</th>
                        <th class="num">Views</th>
                        <th class="bar-cell">Share</th>
                        <th class="num">Users</th>
                        <th class="num">Engagement</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($report['pages'] as $page)
                        <tr>
                            <td><code>{{ $page['path'] }}</code></td>
                            <td class="num"><strong>{{ number_format($page['pageViews']) }}</strong></td>
                            <td class="bar-cell">
                                <div class="track"><div class="fill" style="width:{{ round($page['pageViews'] * 100 / $report['maxPageViews']) }}%"></div></div>
                            </td>
                            <td class="num">{{ number_format($page['activeUsers']) }}</td>
                            <td class="num">{{ $page['engagementRate'] }}%</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </div>
</section>

<section class="panel">
    <div class="panel-head">
        <h2 class="panel-title">Daily Breakdown</h2>
        <span class="muted tnum">{{ count($report['days']) }} day(s)</span>
    </div>
    <div class="table-wrap">
        @if (empty($report['days']))
            <div class="empty-state">No daily traffic data returned for this date range.</div>
        @else
            <table>
                <thead>
                    <tr>
                        <th>Date</th>
                        <th class="num">Users</th>
                        <th class="bar-cell">Volume</th>
                        <th class="num">Sessions</th>
                        <th class="num">Page views</th>
                        <th class="num">Key events</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($report['days'] as $day)
                        <tr>
                            <td class="mono">{{ $day['date'] }}</td>
                            <td class="num"><strong>{{ number_format($day['activeUsers']) }}</strong></td>
                            <td class="bar-cell">
                                <div class="track"><div class="fill" style="width:{{ round($day['activeUsers'] * 100 / $report['maxDailyUsers']) }}%"></div></div>
                            </td>
                            <td class="num">{{ number_format($day['sessions']) }}</td>
                            <td class="num">{{ number_format($day['pageViews']) }}</td>
                            <td class="num">{{ number_format($day['keyEvents']) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </div>
</section>
@endsection
