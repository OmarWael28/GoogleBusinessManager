@extends('layout')
@section('title', 'Rating distribution · '.$location->title)
@section('content')
<div class="breadcrumb">
    <a href="{{ route('locations') }}">Locations</a>
    <span>/</span>
    <a href="{{ route('reviews', $location) }}">Reviews</a>
    <span>/</span>
    <span>Distribution</span>
</div>

<div class="page-head">
    <div>
        <h1>Rating distribution: {{ $location->title }}</h1>
        <p class="page-sub">
            @if ($summary)
                Average {{ $summary['averageRating'] ?? 'n/a' }} from {{ number_format((int) ($summary['reviewCount'] ?? 0)) }} review(s).
            @else
                Summary unavailable right now.
            @endif
        </p>
    </div>
    <div class="page-actions">
        <a class="btn ghost btn-sm" href="{{ route('reviews', $location) }}">← Back to reviews</a>
    </div>
</div>

@include('partials.location-nav')

@php($sampleTotal = max(1, array_sum($counts)))

<section class="panel">
    <div class="panel-head">
        <h2 class="panel-title">Star Breakdown</h2>
        @if ($partial)
            <span class="badge warn">Newest 500 reviews only</span>
        @else
            <span class="muted tnum">{{ number_format(array_sum($counts)) }} counted</span>
        @endif
    </div>
    <div class="panel-body">
        <div class="meter-list">
            @foreach ($counts as $stars => $total)
                @php($pct = array_sum($counts) ? round($total * 100 / $sampleTotal) : 0)
                <div class="meter-row">
                    <div class="meter-top">
                        <span class="meter-name"><span class="stars">{{ $stars }} ★</span></span>
                        <span class="meter-val">{{ number_format($total) }} ({{ $pct }}%)</span>
                    </div>
                    <div class="track"><div class="fill star" style="width:{{ $pct }}%"></div></div>
                </div>
            @endforeach
        </div>
    </div>
</section>
@endsection
