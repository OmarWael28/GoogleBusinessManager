@extends('layout')
@section('title', 'Google Analytics')
@section('content')
<div class="page-head">
    <div>
        <h1>Google Analytics</h1>
        <p class="page-sub">GA4 website properties synced from your connected Google account.</p>
    </div>
    @if ($authorized)
        <div class="page-actions">
            <form class="inline" method="post" action="{{ route('analytics.sync') }}">@csrf
                <button>Refresh from Google</button>
            </form>
        </div>
    @endif
</div>

@if (! $authorized)
    <div class="panel">
        <div class="panel-body">
            <strong>Google Analytics is not authorized yet.</strong>
            <p class="muted" style="margin:.35rem 0 1rem">Reconnect Google and tick the Google Analytics permission to load your GA4 properties and traffic reports.</p>
            <a class="btn" href="{{ route('connect') }}">Authorize Google Analytics</a>
        </div>
    </div>
@elseif ($properties->isEmpty())
    <div class="panel">
        <div class="empty-state">
            <strong>No GA4 properties synced</strong>
            Press “Refresh from Google” to discover your Analytics 4 properties.
        </div>
    </div>
@else
    <div class="panel">
        <div class="panel-body-tight">
            @foreach ($properties as $p)
                <div class="list-row">
                    <div class="list-main">
                        <div class="list-title">{{ $p->title }}</div>
                        <div class="list-sub">{{ $p->account_title }} · Property <span class="mono">{{ $p->propertyId() }}</span></div>
                    </div>
                    <div class="list-links">
                        <a class="btn ghost btn-sm" href="{{ route('analytics.show', $p) }}">View report →</a>
                    </div>
                </div>
            @endforeach
        </div>
    </div>
@endif
@endsection
