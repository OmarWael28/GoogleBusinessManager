@extends('layout')
@section('title', auth()->check() ? 'Dashboard' : 'Sign in')
@section('content')
@guest
    <div class="auth-card">
        <div class="brand-mark" aria-hidden="true">
            <svg width="18" height="18" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.8">
                <rect x="2" y="2" width="5" height="5" rx="1"/>
                <rect x="9" y="2" width="5" height="5" rx="1"/>
                <rect x="2" y="9" width="5" height="5" rx="1"/>
                <path d="M9 11.5h5M11.5 9v5"/>
            </svg>
        </div>
        <h1>Google Business Manager</h1>
        <p>Manage Business Profile reviews, scheduled posts, performance metrics, search keywords, and GA4 website analytics from one console.</p>
        <div class="auth-actions">
            <a class="btn" href="{{ route('google') }}">Continue with Google</a>
            @if (config('google.demo') && app()->isLocal())
                <a class="btn ghost" href="{{ route('demo.login') }}">Open Demo Dashboard</a>
            @endif
        </div>
        <div class="auth-foot">Uses OAuth 2.0 with encrypted offline tokens. No third-party tracking.</div>
    </div>
@else
    @php
        $conn = auth()->user()->connection;
        $publishedCount = (int) ($counts['published'] ?? 0) + (int) ($counts['scheduled'] ?? 0);
        $queuedCount = (int) ($counts['pending'] ?? 0) + (int) ($counts['queued'] ?? 0) + (int) ($counts['publishing'] ?? 0);
        $attentionCount = (int) ($counts['failed'] ?? 0) + (int) ($counts['unknown'] ?? 0) + (int) ($counts['rejected'] ?? 0);
    @endphp

    <div class="page-head">
        <div>
            <h1>Dashboard</h1>
            <p class="page-sub">{{ auth()->user()->name }} · {{ auth()->user()->email }}</p>
        </div>
        <div class="page-actions">
            @if ($conn && $conn->hasBusinessAccess())
                <form class="inline" method="post" action="{{ route('sync') }}">@csrf <button class="ghost btn-sm">Sync locations</button></form>
            @endif
            @if ($conn && $conn->hasAnalyticsAccess())
                <form class="inline" method="post" action="{{ route('analytics.sync') }}">@csrf <button class="ghost btn-sm">Sync GA4</button></form>
            @endif
        </div>
    </div>

    @if ($schedulerDown)
        <div class="alert bad" role="alert">Posts are waiting but the scheduler is not running. Start <code>php artisan schedule:work</code>.</div>
    @endif
    @if ($workerDown)
        <div class="alert bad" role="alert">Posts are stuck in the queue. Start <code>php artisan queue:work</code>.</div>
    @endif

    @if (! $conn || ! $conn->hasBusinessAccess())
        <div class="alert warn">
            <div><strong>Action required:</strong> <a class="link" href="{{ route('connect') }}">authorize access to Google Business Profile</a> to manage locations, reviews, and posts.</div>
        </div>
    @endif

    <div class="kpi-grid">
        <div class="kpi">
            <div class="kpi-label">Locations</div>
            <div class="kpi-value">{{ number_format($locations) }}</div>
            <div class="kpi-sub"><a class="link" href="{{ route('locations') }}">Manage profiles →</a></div>
        </div>
        <div class="kpi">
            <div class="kpi-label">GA4 Properties</div>
            <div class="kpi-value">{{ number_format($analyticsProperties) }}</div>
            <div class="kpi-sub">
                @if ($conn && $conn->hasAnalyticsAccess())
                    <a class="link" href="{{ route('analytics') }}">Open analytics →</a>
                @else
                    <a class="link" href="{{ route('connect') }}">Authorize GA4 →</a>
                @endif
            </div>
        </div>
        <div class="kpi">
            <div class="kpi-label">Published &amp; Scheduled</div>
            <div class="kpi-value">{{ number_format($publishedCount) }}</div>
            <div class="kpi-sub">{{ number_format($queuedCount) }} waiting in queue</div>
        </div>
        <div class="kpi">
            <div class="kpi-label">Needs Attention</div>
            <div class="kpi-value">{{ number_format($attentionCount) }}</div>
            <div class="kpi-sub">{{ $attentionCount ? 'Failed, unknown, or rejected' : 'All clear' }}</div>
        </div>
    </div>

    <div class="grid-2">
        <section class="panel">
            <div class="panel-head">
                <h2 class="panel-title">Business Locations</h2>
                <a class="link" href="{{ route('locations') }}" style="font-size:12.5px">View all</a>
            </div>
            <div class="panel-body-tight">
                @forelse ($locationList as $l)
                    <div class="list-row">
                        <div class="list-main">
                            <div class="list-title">{{ $l->title }}</div>
                            <div class="list-sub">{{ $l->account_title }}@if ($l->address) · {{ $l->address }}@endif</div>
                        </div>
                        <div class="list-links">
                            <a class="btn ghost btn-sm" href="{{ route('performance', $l) }}">Performance</a>
                            <a class="btn ghost btn-sm" href="{{ route('keywords', $l) }}">Keywords</a>
                            <a class="btn ghost btn-sm" href="{{ route('reviews', $l) }}">Reviews</a>
                            <a class="btn ghost btn-sm" href="{{ route('posts', $l) }}">Posts</a>
                        </div>
                    </div>
                @empty
                    <div class="empty-state">
                        <strong>No locations synced</strong>
                        <a class="link" href="{{ route('locations') }}">Load your locations from Google</a>
                    </div>
                @endforelse
            </div>
        </section>

        <section class="panel">
            <div class="panel-head">
                <h2 class="panel-title">Google Analytics (GA4)</h2>
                <a class="link" href="{{ route('analytics') }}" style="font-size:12.5px">View all</a>
            </div>
            <div class="panel-body-tight">
                @if (! $conn || ! $conn->hasAnalyticsAccess())
                    <div class="empty-state">
                        <strong>GA4 not connected</strong>
                        <a class="link" href="{{ route('connect') }}">Authorize Google Analytics</a> to view website traffic and channels.
                    </div>
                @else
                    @forelse ($propertyList as $prop)
                        <div class="list-row">
                            <div class="list-main">
                                <div class="list-title">{{ $prop->title }}</div>
                                <div class="list-sub">{{ $prop->account_title }} · <span class="mono">{{ $prop->propertyId() }}</span></div>
                            </div>
                            <div class="list-links">
                                <a class="btn ghost btn-sm" href="{{ route('analytics.show', $prop) }}">View report</a>
                            </div>
                        </div>
                    @empty
                        <div class="empty-state">
                            <strong>No GA4 properties synced</strong>
                            <a class="link" href="{{ route('analytics') }}">Load your GA4 properties from Google</a>
                        </div>
                    @endforelse
                @endif
            </div>
        </section>
    </div>

    <div class="grid-2">
        <section class="panel">
            <div class="panel-head">
                <h2 class="panel-title">Needs Attention</h2>
                @if ($attention->isNotEmpty())
                    <span class="badge bad">{{ $attention->count() }} item(s)</span>
                @endif
            </div>
            <div class="panel-body-tight">
                @forelse ($attention as $p)
                    <div class="list-row">
                        <div class="list-main">
                            <div class="list-title">
                                <a class="link" href="{{ route('posts', $p->location_id) }}">{{ \Illuminate\Support\Str::limit($p->payload['summary'] ?? 'Untitled post', 70) }}</a>
                            </div>
                            <div class="list-sub">{{ $p->error ?: 'Check post status on Google.' }}</div>
                        </div>
                        <span class="badge {{ $p->status === 'unknown' ? 'warn' : 'bad' }}">{{ ucfirst($p->status) }}</span>
                    </div>
                @empty
                    <div class="empty-state">No failed, unknown, or rejected posts.</div>
                @endforelse
            </div>
        </section>

        <section class="panel">
            <div class="panel-head">
                <h2 class="panel-title">Publishing Pipeline</h2>
            </div>
            <div class="panel-body">
                @if ($counts->isEmpty())
                    <p class="muted" style="margin:0">No posts created yet. Open any location to publish or schedule a local post.</p>
                @else
                    <div class="meter-list">
                        @php($totalPosts = max(1, $counts->sum()))
                        @foreach ($counts as $status => $total)
                            <div class="meter-row">
                                <div class="meter-top">
                                    <span class="meter-name">{{ ucfirst($status) }}</span>
                                    <span class="meter-val">{{ number_format($total) }}</span>
                                </div>
                                <div class="track"><div class="fill {{ in_array($status, ['published', 'scheduled']) ? '' : 'neutral' }}" style="width:{{ round($total * 100 / $totalPosts) }}%"></div></div>
                            </div>
                        @endforeach
                    </div>
                @endif
            </div>
        </section>
    </div>
@endguest
@endsection
