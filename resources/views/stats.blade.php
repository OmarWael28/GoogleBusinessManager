@extends('layout')
@section('title', 'Rating distribution')
@section('content')
<p><a href="{{ route('reviews', $location) }}">← Reviews</a></p>
<h1>Rating distribution: {{ $location->title }}</h1>
<p>Average {{ $summary['averageRating'] ?? 'n/a' }} from {{ $summary['reviewCount'] ?? 0 }} review(s).</p>
@if ($partial) <p class="muted">The bars cover the newest 500 reviews only.</p> @endif
@foreach ($counts as $stars => $total)
    <label>{{ $stars }} ★: {{ $total }} <progress value="{{ $total }}" max="{{ max(1, array_sum($counts)) }}"></progress></label>
@endforeach
@endsection
