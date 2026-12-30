@extends('layout')
@section('title', 'Post · '.$location->title)
@section('content')
<div class="breadcrumb">
    <a href="{{ route('locations') }}">Locations</a>
    <span>/</span>
    <a href="{{ route('posts', $location) }}">Posts</a>
    <span>/</span>
    <span>Detail</span>
</div>

<div class="page-head">
    <div>
        <h1>{{ $post['event']['title'] ?? 'Local Post' }}</h1>
        <p class="page-sub">
            {{ ucfirst(strtolower($post['topicType'] ?? 'standard')) }} · {{ ucfirst(strtolower($post['state'] ?? 'unknown')) }}
            @isset($post['createTime']) · <time datetime="{{ $post['createTime'] }}">{{ $post['createTime'] }}</time> @endisset
        </p>
    </div>
    <div class="page-actions">
        <a class="btn ghost btn-sm" href="{{ route('posts', $location) }}">← Back to posts</a>
        @if (str_starts_with($post['searchUrl'] ?? '', 'https://'))
            <a class="btn btn-sm" href="{{ $post['searchUrl'] }}" rel="noopener" target="_blank">View on Google ↗</a>
        @endif
    </div>
</div>

<section class="panel">
    <div class="panel-body">
        <p style="margin:0;white-space:pre-line;line-height:1.65">{{ $post['summary'] ?? '' }}</p>
        @if (isset($post['offer']['couponCode']))
            <p style="margin:1rem 0 0">Offer code: <code>{{ $post['offer']['couponCode'] }}</code></p>
        @endif
        @if (isset($post['callToAction']['actionType']))
            <p style="margin:.75rem 0 0" class="muted">
                Call to action: <strong>{{ str_replace('_', ' ', $post['callToAction']['actionType']) }}</strong>
                @isset($post['callToAction']['url']) · <a class="link" href="{{ $post['callToAction']['url'] }}" rel="noopener" target="_blank">{{ $post['callToAction']['url'] }}</a> @endisset
            </p>
        @endif
    </div>
</section>
@endsection
