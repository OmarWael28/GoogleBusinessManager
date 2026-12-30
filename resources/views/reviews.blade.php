@extends('layout')
@section('title', 'Reviews · '.$location->title)
@section('content')
<div class="breadcrumb">
    <a href="{{ route('locations') }}">Locations</a>
    <span>/</span>
    <span>{{ $location->title }}</span>
</div>

<div class="page-head">
    <div>
        <h1>Reviews</h1>
        <p class="page-sub">{{ $location->title }} · Respond to customer reviews on Google</p>
    </div>
    <div class="page-actions">
        <a class="btn ghost btn-sm" href="{{ route('stats', $location) }}">Rating distribution</a>
    </div>
</div>

@include('partials.location-nav')

@if ($summary)
    <div class="kpi-grid">
        <div class="kpi">
            <div class="kpi-label">Average rating</div>
            <div class="kpi-value">{{ $summary['averageRating'] ?? 'n/a' }} <span class="stars" aria-hidden="true">★</span></div>
            <div class="kpi-sub">Out of 5.0 stars</div>
        </div>
        <div class="kpi">
            <div class="kpi-label">Total reviews</div>
            <div class="kpi-value">{{ number_format((int) ($summary['reviewCount'] ?? 0)) }}</div>
            <div class="kpi-sub"><a class="link" href="{{ route('stats', $location) }}">View breakdown →</a></div>
        </div>
        <div class="kpi">
            <div class="kpi-label">Shown on page</div>
            <div class="kpi-value">{{ count($data['reviews'] ?? []) }}</div>
            <div class="kpi-sub">{{ $unanswered ? 'Unanswered filter active' : 'All reviews' }}</div>
        </div>
    </div>
@endif

<div class="toolbar">
    <div class="segmented" aria-label="Review filter">
        <a href="{{ route('reviews', $location) }}" @if (! $unanswered) aria-current="true" @endif>All reviews</a>
        <a href="{{ route('reviews', [$location, 'filter' => 'unanswered']) }}" @if ($unanswered) aria-current="true" @endif>Unanswered only</a>
    </div>
    @if ($unanswered)
        <span class="muted" style="font-size:12.5px">Showing unanswered reviews from the current page only.</span>
    @endif
</div>

@forelse ($data['reviews'] ?? [] as $v)
    @include('partials.review')
@empty
    <div class="panel">
        <div class="empty-state">
            <strong>{{ $unanswered ? 'All caught up on this page' : 'No reviews returned' }}</strong>
            {{ $unanswered ? 'No unanswered reviews on this page.' : 'Google only returns reviews for verified locations.' }}
        </div>
    </div>
@endforelse

@isset($data['nextPageToken'])
    <div class="pagination-bar">
        <span></span>
        <a class="btn ghost btn-sm" href="{{ route('reviews', [$location, 'page' => $data['nextPageToken']] + ($unanswered ? ['filter' => 'unanswered'] : [])) }}">Older reviews →</a>
    </div>
@endisset
@endsection
