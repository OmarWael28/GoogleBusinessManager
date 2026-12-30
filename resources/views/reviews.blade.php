@extends('layout')
@section('title', 'Reviews')
@section('content')
<h1>Reviews: {{ $location->title }}</h1>
<p>
    @if ($summary) Average {{ $summary['averageRating'] ?? 'n/a' }} from {{ $summary['reviewCount'] ?? 0 }} review(s) · @endif
    <a href="{{ route('stats', $location) }}">Rating distribution</a> · <a href="{{ route('posts', $location) }}">Posts</a>
</p>
<p>
    @if ($unanswered) <a href="{{ route('reviews', $location) }}">Show all</a> · showing unanswered reviews from this page only
    @else <a href="{{ route('reviews', [$location, 'filter' => 'unanswered']) }}">Show unanswered only</a> @endif
</p>
@forelse ($data['reviews'] ?? [] as $v)
    @include('partials.review')
@empty
    <p>{{ $unanswered ? 'No unanswered reviews on this page.' : 'No reviews. Google only returns reviews for verified locations.' }}</p>
@endforelse
@isset($data['nextPageToken'])
    <a href="{{ route('reviews', [$location, 'page' => $data['nextPageToken']] + ($unanswered ? ['filter' => 'unanswered'] : [])) }}">Older reviews</a>
@endisset
@endsection
