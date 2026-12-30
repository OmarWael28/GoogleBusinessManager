@extends('layout')
@section('title', 'Posts · '.$location->title)
@section('content')
<div class="breadcrumb">
    <a href="{{ route('locations') }}">Locations</a>
    <span>/</span>
    <span>{{ $location->title }}</span>
</div>

<div class="page-head">
    <div>
        <h1>Posts: {{ $location->title }}</h1>
        <p class="page-sub">Publish updates, events, and offers to Google Search &amp; Maps</p>
    </div>
</div>

@include('partials.location-nav')

<div class="grid-composer">
    <div class="sticky-col">
        @if ($location->removed_at)
            <div class="alert bad">Google no longer lists this location, so new posts are disabled.</div>
        @else
            <section class="panel">
                <div class="panel-head">
                    <h2 class="panel-title">New Post</h2>
                </div>
                <div class="panel-body">
                    <form method="post" action="{{ route('posts.store', $location) }}" enctype="multipart/form-data">@csrf
                        <input type="hidden" name="form_id" value="{{ \Illuminate\Support\Str::uuid() }}">

                        <label class="field">Type
                            <select name="type" id="type">
                                @foreach (['STANDARD' => 'Update', 'EVENT' => 'Event', 'OFFER' => 'Offer'] as $value => $text)
                                    <option value="{{ $value }}" @selected(old('type') === $value)>{{ $text }}</option>
                                @endforeach
                            </select>
                        </label>

                        <div data-for="EVENT OFFER">
                            <label class="field">Title
                                <input type="text" name="title" maxlength="58" value="{{ old('title') }}" placeholder="Short headline (max 58 chars)">
                            </label>
                            <div class="field-row">
                                <label class="field">Start date <input type="date" name="start" value="{{ old('start') }}"></label>
                                <label class="field">End date <input type="date" name="end" value="{{ old('end') }}"></label>
                            </div>
                        </div>

                        <label class="field" data-for="OFFER">Offer code (optional)
                            <input type="text" name="coupon" maxlength="58" value="{{ old('coupon') }}" placeholder="e.g. SAVE20">
                        </label>

                        <label class="field">Text
                            <textarea name="summary" id="summary" maxlength="1500" required placeholder="Write your update for customers…">{{ old('summary') }}</textarea>
                            <span class="field-hint"><span>Shown publicly on Google</span><span class="tnum" id="count"></span></span>
                        </label>

                        <div data-for="STANDARD EVENT">
                            <label class="field">Call-to-action button
                                <select name="action" id="action">
                                    <option value="">No button</option>
                                    @foreach (['BOOK' => 'Book', 'ORDER' => 'Order online', 'SHOP' => 'Buy', 'LEARN_MORE' => 'Learn more', 'SIGN_UP' => 'Sign up', 'CALL' => 'Call now'] as $value => $text)
                                        <option value="{{ $value }}" @selected(old('action') === $value)>{{ $text }}</option>
                                    @endforeach
                                </select>
                            </label>
                            <label class="field" id="link">Button link
                                <input type="url" name="url" placeholder="https://example.com" value="{{ old('url') }}">
                            </label>
                        </div>

                        <label class="field">Photo (JPG/PNG, ≥ 250×250, max 5 MB)
                            <input type="file" name="image" id="image" accept="image/jpeg,image/png">
                        </label>
                        <img class="preview-img" id="preview" alt="Selected photo preview" hidden>

                        <label class="field">Publish at (your time zone · empty = now)
                            <input type="datetime-local" name="publish_at" value="{{ old('publish_at') }}">
                        </label>
                        <input type="hidden" name="timezone" value="{{ old('timezone', 'UTC') }}">

                        <button style="width:100%;justify-content:center">Publish or schedule</button>
                    </form>
                </div>
            </section>
        @endif
    </div>

    <div>
        <div class="section-head" style="margin-top:0">
            <h2>Your Queue</h2>
            <span class="muted tnum">{{ $local->count() }} recent</span>
        </div>

        @forelse ($local as $p)
            @php
                $when = isset($p->payload['scheduledTime']) ? \Illuminate\Support\Carbon::parse($p->payload['scheduledTime']) : $p->publish_at;
                $badgeClass = match ($p->status) {
                    'published', 'scheduled' => 'ok',
                    'pending', 'queued', 'publishing', 'unknown' => 'warn',
                    'failed', 'rejected' => 'bad',
                    default => '',
                };
            @endphp
            <div class="post-item">
                <div class="post-item-head">
                    <div style="display:flex;align-items:center;gap:.5rem;flex-wrap:wrap">
                        <span class="badge {{ $badgeClass }}">{{ ucfirst($p->status) }}</span>
                        <time class="muted" style="font-size:12px" datetime="{{ $when->toIso8601String() }}">{{ $when }} UTC</time>
                    </div>
                    <div style="display:flex;gap:.35rem;flex-wrap:wrap">
                        @if ($p->status === 'failed' && ! $location->removed_at)
                            <form class="inline" method="post" action="{{ route('posts.retry', [$location, $p->id]) }}">@csrf
                                <button class="btn-sm">Try again</button>
                            </form>
                        @endif
                        @if (in_array($p->status, ['pending', 'queued', 'failed', 'unknown', 'rejected']))
                            <form class="inline" method="post" action="{{ route('posts.queued', [$location, $p->id]) }}" data-confirm="Remove this post from the queue?">@csrf @method('DELETE')
                                <button class="ghost btn-sm">{{ in_array($p->status, ['pending', 'queued']) ? 'Cancel post' : 'Dismiss' }}</button>
                            </form>
                        @endif
                    </div>
                </div>
                <p style="margin:0 0 .5rem;color:var(--ink-2)">{{ $p->payload['summary'] ?? '' }}</p>
                @if ($p->error)
                    <div class="alert bad" style="margin:.5rem 0 0">{{ $p->error }}</div>
                @endif
                @if ($p->status === 'unknown')
                    <p class="muted" style="margin:.4rem 0 0">Check “On Google” before creating it again.</p>
                @endif
                @if ($p->status === 'pending')
                    <form class="link-bar" method="post" action="{{ route('posts.queued', [$location, $p->id]) }}">@csrf @method('PATCH')
                        <input type="datetime-local" name="publish_at" required style="width:auto;margin:0;padding:.34rem .55rem;font-size:12.5px">
                        <input type="hidden" name="timezone" value="UTC">
                        <button class="ghost btn-sm">Reschedule</button>
                    </form>
                @endif
            </div>
        @empty
            <div class="panel">
                <div class="empty-state">Nothing queued yet.</div>
            </div>
        @endforelse

        <div class="section-head">
            <h2>On Google</h2>
            <span class="muted tnum">{{ count($data['localPosts'] ?? []) }} shown</span>
        </div>

        @if ($googleError)
            <div class="alert bad" role="alert">{{ $googleError }}</div>
        @else
            @forelse ($data['localPosts'] ?? [] as $p)
                @php($postId = \Illuminate\Support\Str::afterLast($p['name'], '/'))
                @php($url = route('posts.change', [$location, $postId]))
                <div class="post-item">
                    <div class="post-item-head">
                        <div style="display:flex;align-items:center;gap:.45rem;flex-wrap:wrap">
                            <span class="badge">{{ ucfirst(strtolower($p['topicType'] ?? 'standard')) }}</span>
                            <span class="badge {{ ($p['state'] ?? '') === 'LIVE' ? 'ok' : 'warn' }}">{{ ucfirst(strtolower($p['state'] ?? 'unknown')) }}</span>
                            @isset($p['event']['title'])
                                <strong style="font-size:13px">{{ $p['event']['title'] }}</strong>
                            @endisset
                        </div>
                        <a class="link" style="font-size:12.5px" href="{{ route('post', [$location, $postId]) }}">Details →</a>
                    </div>
                    <form method="post" action="{{ $url }}">@csrf @method('PATCH')
                        <label class="field">Text
                            <textarea name="summary" maxlength="1500" required>{{ $p['summary'] ?? '' }}</textarea>
                        </label>
                        <div class="reply-actions">
                            <button class="btn-sm">Save text</button>
                        </div>
                    </form>
                    <form class="inline" style="margin-top:.5rem" method="post" action="{{ $url }}" data-confirm="Delete this post from Google? This cannot be undone.">@csrf @method('DELETE')
                        <button class="danger btn-sm">Delete</button>
                    </form>
                </div>
            @empty
                <div class="panel">
                    <div class="empty-state">No posts on Google for this location.</div>
                </div>
            @endforelse
            @isset($data['nextPageToken'])
                <div class="pagination-bar">
                    <span></span>
                    <a class="btn ghost btn-sm" href="{{ route('posts', [$location, 'page' => $data['nextPageToken']]) }}">Next page →</a>
                </div>
            @endisset
        @endif
    </div>
</div>

<script>
(() => {
    const $ = id => document.getElementById(id);
    if (!$('type')) return;
    const update = () => {
        document.querySelectorAll('[data-for]').forEach(el => {
            const on = el.dataset.for.split(' ').includes($('type').value);
            el.hidden = !on;
            el.querySelectorAll('input,select').forEach(i => i.disabled = !on);
        });
        const needsLink = !['', 'CALL'].includes($('action').value) && !$('action').disabled;
        $('link').hidden = !needsLink;
        $('link').querySelector('input').disabled = !needsLink;
        $('link').querySelector('input').required = needsLink;
        $('count').textContent = $('summary').value.length + ' / 1500';
    };
    ['type', 'action'].forEach(id => $(id).addEventListener('change', update));
    $('summary').addEventListener('input', update);
    let previewUrl = null;
    $('image').addEventListener('change', () => {
        if (previewUrl) { URL.revokeObjectURL(previewUrl); previewUrl = null; }
        const file = $('image').files[0];
        $('preview').hidden = !file;
        if (file) {
            previewUrl = URL.createObjectURL(file);
            $('preview').src = previewUrl;
        }
    });
    update();
})();
</script>
@endsection
