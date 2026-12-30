@extends('layout')
@section('title', 'Review')
@section('content')
<p><a href="{{ route('reviews', $location) }}">← Reviews</a></p>
<h1>{{ $location->title }}</h1>
@include('partials.review')
@endsection
