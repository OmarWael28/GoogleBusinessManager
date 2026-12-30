@extends('layout')
@section('title', 'Review · '.$location->title)
@section('content')
<div class="breadcrumb">
    <a href="{{ route('locations') }}">Locations</a>
    <span>/</span>
    <a href="{{ route('reviews', $location) }}">Reviews</a>
    <span>/</span>
    <span>Detail</span>
</div>
<div class="page-head">
    <div>
        <h1>{{ $location->title }}</h1>
        <p class="page-sub">Single review permalink</p>
    </div>
    <div class="page-actions">
        <a class="btn ghost btn-sm" href="{{ route('reviews', $location) }}">← Back to reviews</a>
    </div>
</div>
@include('partials.review')
@endsection
