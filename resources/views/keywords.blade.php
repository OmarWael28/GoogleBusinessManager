@extends('layout')
@section('title', 'Search keywords · '.$location->title)
@section('content')
<div class="breadcrumb">
    <a href="{{ route('locations') }}">Locations</a>
    <span>/</span>
    <span>{{ $location->title }}</span>
</div>

<div class="page-head">
    <div>
        <h1>Search keywords</h1>
        <p class="page-sub">Monthly Google Search queries that surfaced {{ $location->title }} ({{ $startMonth }} to {{ $endMonth }})</p>
    </div>
    <div class="page-actions">
        <a class="btn ghost btn-sm" href="{{ route('keywords', [$location, 'start_month' => $startMonth, 'end_month' => $endMonth, 'refresh' => 1] + ($search !== '' ? ['q' => $search] : []) + ($page ? ['page' => $page] : [])) }}">Refresh</a>
    </div>
</div>

@include('partials.location-nav')

<div class="toolbar">
    <form class="filter-form left" method="get" action="{{ route('keywords', $location) }}">
        <label>Start month
            <input type="month" name="start_month" value="{{ $startMonth }}" min="{{ $minMonth }}" max="{{ $maxMonth }}" required>
        </label>
        <label>End month
            <input type="month" name="end_month" value="{{ $endMonth }}" min="{{ $minMonth }}" max="{{ $maxMonth }}" required>
        </label>
        <label>Filter query
            <input type="search" name="q" value="{{ $search }}" maxlength="100" placeholder="Filter keywords…">
        </label>
        <button class="btn-sm">Apply</button>
        @if ($search !== '')
            <a class="btn ghost btn-sm" href="{{ route('keywords', [$location, 'start_month' => $startMonth, 'end_month' => $endMonth]) }}">Clear</a>
        @endif
    </form>
</div>

@php
    $exactSum = collect($items)->where('isThreshold', false)->sum('value');
    $thresholdCount = collect($items)->where('isThreshold', true)->count();
@endphp

<div class="kpi-grid">
    <div class="kpi">
        <div class="kpi-label">Keywords shown</div>
        <div class="kpi-value">{{ number_format(count($items)) }}</div>
        <div class="kpi-sub">
            @if ($search !== '')
                Matched “{{ $search }}” out of {{ $totalScanned }}{{ $truncated ? ' (first 500)' : '' }}
            @else
                Page ranked by Google
            @endif
        </div>
    </div>
    <div class="kpi">
        <div class="kpi-label">Reported impressions</div>
        <div class="kpi-value">{{ number_format($exactSum) }}</div>
        <div class="kpi-sub">Sum of exact counts shown</div>
    </div>
    <div class="kpi">
        <div class="kpi-label">Privacy-thresholded</div>
        <div class="kpi-value">{{ number_format($thresholdCount) }}</div>
        <div class="kpi-sub">Below Google’s disclosure floor</div>
    </div>
</div>

<section class="panel">
    <div class="panel-head">
        <h2 class="panel-title">Query Impressions</h2>
        <span class="muted" style="font-size:12px">Counts marked <code>&lt; N</code> are privacy-thresholded by Google</span>
    </div>
    <div class="table-wrap">
        @if (empty($items))
            <div class="empty-state">
                <strong>No keywords found</strong>
                {{ $search !== '' ? 'No search keywords matched “'.$search.'” in this period.' : 'No monthly search keyword impressions were returned for this period.' }}
            </div>
        @else
            <table>
                <thead>
                    <tr>
                        <th class="num" style="width:44px">#</th>
                        <th>Search keyword</th>
                        <th class="num">Impressions</th>
                        <th class="bar-cell">Relative volume</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($items as $index => $item)
                        <tr>
                            <td class="num muted">{{ $index + 1 }}</td>
                            <td><strong>{{ $item['keyword'] }}</strong></td>
                            <td class="num">
                                @if ($item['isThreshold'])
                                    <span class="badge" title="Exact count hidden by Google below this privacy threshold">{{ $item['display'] }}</span>
                                @else
                                    {{ $item['display'] }}
                                @endif
                            </td>
                            <td class="bar-cell">
                                <div class="track">
                                    <div class="fill {{ $item['isThreshold'] ? 'neutral' : '' }}" style="width:{{ round(($item['value'] ?? $item['threshold'] ?? 0) * 100 / $maxImpressions) }}%"></div>
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </div>
</section>

@if ($page || $nextPage)
    <div class="pagination-bar">
        <div>
            @if ($page)
                <a class="btn ghost btn-sm" href="{{ route('keywords', [$location, 'start_month' => $startMonth, 'end_month' => $endMonth]) }}">← First page</a>
            @endif
        </div>
        <div>
            @if ($nextPage)
                <a class="btn ghost btn-sm" href="{{ route('keywords', [$location, 'start_month' => $startMonth, 'end_month' => $endMonth, 'page' => $nextPage]) }}">Next page →</a>
            @endif
        </div>
    </div>
@endif
@endsection
