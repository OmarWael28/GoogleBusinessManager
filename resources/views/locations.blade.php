@extends('layout')
@section('title', 'Locations')
@section('content')
<h1>Locations</h1>
<form method="post" action="{{ route('sync') }}">@csrf <button>Refresh from Google</button></form>
@forelse ($locations as $l)
    <div class="card">
        <b>{{ $l->title }}</b><br><span class="muted">{{ $l->account_title }}@if ($l->address) · {{ $l->address }}@endif</span><br>
        <a href="{{ route('reviews', $l) }}">Reviews</a> · <a href="{{ route('posts', $l) }}">Posts</a>
    </div>
@empty
    <p>No locations yet. Press “Refresh from Google” to load them.</p>
@endforelse
@endsection
