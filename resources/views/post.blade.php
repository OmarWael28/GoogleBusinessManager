@extends('layout')
@section('title', 'Post')
@section('content')
<p><a href="{{ route('posts', $location) }}">← Posts</a></p>
<h1>{{ $post['event']['title'] ?? 'Post' }}</h1>
<p class="muted">{{ ucfirst(strtolower($post['topicType'] ?? 'standard')) }} · {{ ucfirst(strtolower($post['state'] ?? 'unknown')) }}
    @isset($post['createTime']) · <time datetime="{{ $post['createTime'] }}">{{ $post['createTime'] }}</time> @endisset</p>
<p style="white-space:pre-line">{{ $post['summary'] ?? '' }}</p>
@if (isset($post['offer']['couponCode'])) <p>Offer code: {{ $post['offer']['couponCode'] }}</p> @endif
@if (isset($post['callToAction']['actionType'])) <p>Button: {{ str_replace('_', ' ', $post['callToAction']['actionType']) }} {{ $post['callToAction']['url'] ?? '' }}</p> @endif
@if (str_starts_with($post['searchUrl'] ?? '', 'https://')) <p><a href="{{ $post['searchUrl'] }}" rel="noopener" target="_blank">View on Google</a></p> @endif
@endsection
