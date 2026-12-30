@extends('layout')
@section('title', 'Locations')
@section('content')
<div class="page-head">
    <div>
        <h1>Locations</h1>
        <p class="page-sub">Verified Google Business Profile locations synced from your connected account.</p>
    </div>
    <div class="page-actions">
        <form class="inline" method="post" action="{{ route('sync') }}">@csrf
            <button>Refresh from Google</button>
        </form>
    </div>
</div>

@if ($locations->isEmpty())
    <div class="panel">
        <div class="empty-state">
            <strong>No locations yet</strong>
            Press “Refresh from Google” to load your Business Profiles.
        </div>
    </div>
@else
    <div class="panel">
        <div class="panel-body-tight">
            @foreach ($locations as $l)
                <div class="list-row" style="align-items:flex-start">
                    <div class="list-main">
                        <div class="list-title">{{ $l->title }}</div>
                        <div class="list-sub">
                            {{ $l->account_title }}@if ($l->address) · {{ $l->address }}@endif
                            @if ($l->analyticsProperty && ! $l->analyticsProperty->removed_at)
                                · <span class="badge info">GA4: {{ $l->analyticsProperty->title }}</span>
                            @endif
                        </div>

                        @if ($analyticsProperties->isNotEmpty())
                            <form class="link-bar" method="post" action="{{ route('locations.analytics', $l) }}">@csrf @method('PATCH')
                                <span class="muted" style="font-size:12px">Linked GA4:</span>
                                <select name="analytics_property_id" aria-label="GA4 property for {{ $l->title }}">
                                    <option value="">Not linked</option>
                                    @foreach ($analyticsProperties as $prop)
                                        <option value="{{ $prop->id }}" @selected($l->analytics_property_id === $prop->id)>{{ $prop->title }} ({{ $prop->account_title }})</option>
                                    @endforeach
                                </select>
                                <button class="ghost btn-sm">Save</button>
                            </form>
                        @endif
                    </div>

                    <div class="list-links">
                        <a class="btn ghost btn-sm" href="{{ route('performance', $l) }}">Performance</a>
                        <a class="btn ghost btn-sm" href="{{ route('keywords', $l) }}">Keywords</a>
                        <a class="btn ghost btn-sm" href="{{ route('reviews', $l) }}">Reviews</a>
                        <a class="btn ghost btn-sm" href="{{ route('posts', $l) }}">Posts</a>
                        @if ($l->analyticsProperty && ! $l->analyticsProperty->removed_at)
                            <a class="btn ghost btn-sm" href="{{ route('analytics.show', $l->analyticsProperty) }}">Website Analytics</a>
                        @endif
                    </div>
                </div>
            @endforeach
        </div>
    </div>
@endif
@endsection
