@extends('layout')
@section('title', 'Settings')
@section('content')
@php($conn = auth()->user()->connection)
<div class="page-head">
    <div>
        <h1>Settings</h1>
        <p class="page-sub">Manage your Google OAuth connection and granted API scopes.</p>
    </div>
</div>

<section class="panel" style="margin-bottom:1rem">
    <div class="panel-head">
        <h2 class="panel-title">Account</h2>
    </div>
    <div class="panel-body">
        <div class="list-title">{{ auth()->user()->name }}</div>
        <div class="list-sub">{{ auth()->user()->email }}</div>
    </div>
</section>

<section class="panel">
    <div class="panel-head">
        <h2 class="panel-title">Google API Integrations</h2>
        <a class="btn btn-sm" href="{{ route('connect') }}">{{ $conn ? 'Reconnect Google' : 'Connect Google' }}</a>
    </div>
    <div class="panel-body-tight">
        <div class="list-row">
            <div class="list-main">
                <div class="list-title">Google Business Profile: {{ $conn?->hasBusinessAccess() ? 'authorized' : 'not connected' }}</div>
                <div class="list-sub">Locations, reviews, local posts, performance metrics, and monthly search keywords.</div>
            </div>
            <span class="badge {{ $conn?->hasBusinessAccess() ? 'ok' : '' }}">
                <span class="dot"></span>{{ $conn?->hasBusinessAccess() ? 'Authorized' : 'Not connected' }}
            </span>
        </div>
        <div class="list-row">
            <div class="list-main">
                <div class="list-title">Google Analytics (GA4): {{ $conn?->hasAnalyticsAccess() ? 'authorized' : 'not connected' }}</div>
                <div class="list-sub">Read-only access to GA4 properties, traffic reports, channels, top pages, and realtime active users.</div>
            </div>
            <span class="badge {{ $conn?->hasAnalyticsAccess() ? 'ok' : '' }}">
                <span class="dot"></span>{{ $conn?->hasAnalyticsAccess() ? 'Authorized' : 'Not connected' }}
            </span>
        </div>
    </div>
    @if ($conn)
        <div class="panel-body" style="border-top:1px solid var(--border);display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:1rem">
            <p class="muted" style="margin:0">Disconnecting revokes and removes stored tokens. Scheduled posts that come due while disconnected will fail.</p>
            <form method="post" action="{{ route('disconnect') }}" data-confirm="Disconnect Google?">@csrf
                <button class="danger btn-sm">Disconnect Google</button>
            </form>
        </div>
    @endif
</section>
@endsection
