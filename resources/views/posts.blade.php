@extends('layout')
@section('title', 'Posts')
@section('content')
<h1>Posts: {{ $location->title }}</h1>
<p><a href="{{ route('reviews', $location) }}">Reviews</a></p>

@if ($location->removed_at)
    <p class="bad">Google no longer lists this location, so new posts are disabled.</p>
@else
<h2>New post</h2>
<form class="card" method="post" action="{{ route('posts.store', $location) }}" enctype="multipart/form-data">@csrf
    <input type="hidden" name="form_id" value="{{ \Illuminate\Support\Str::uuid() }}">
    <label>Type <select name="type" id="type">
        @foreach (['STANDARD' => 'Update', 'EVENT' => 'Event', 'OFFER' => 'Offer'] as $value => $text)
            <option value="{{ $value }}" @selected(old('type') === $value)>{{ $text }}</option>
        @endforeach
    </select></label>
    <div data-for="EVENT OFFER">
        <label>Title <input type="text" name="title" maxlength="58" value="{{ old('title') }}"></label>
        <label>Start date <input type="date" name="start" value="{{ old('start') }}"></label>
        <label>End date <input type="date" name="end" value="{{ old('end') }}"></label>
    </div>
    <label data-for="OFFER">Offer code (optional) <input type="text" name="coupon" maxlength="58" value="{{ old('coupon') }}"></label>
    <label>Text <textarea name="summary" id="summary" maxlength="1500" required>{{ old('summary') }}</textarea>
        <span class="muted" id="count"></span></label>
    <div data-for="STANDARD EVENT">
        <label>Button <select name="action" id="action">
            <option value="">No button</option>
            @foreach (['BOOK' => 'Book', 'ORDER' => 'Order online', 'SHOP' => 'Buy', 'LEARN_MORE' => 'Learn more', 'SIGN_UP' => 'Sign up', 'CALL' => 'Call now'] as $value => $text)
                <option value="{{ $value }}" @selected(old('action') === $value)>{{ $text }}</option>
            @endforeach
        </select></label>
        <label id="link">Button link <input type="url" name="url" placeholder="https://" value="{{ old('url') }}"></label>
    </div>
    <label>Photo (JPG or PNG, at least 250×250, up to 5 MB)
        <input type="file" name="image" id="image" accept="image/jpeg,image/png"></label>
    <img id="preview" alt="Selected photo preview" hidden>
    <label>Publish at, in your time zone (empty = now) <input type="datetime-local" name="publish_at" value="{{ old('publish_at') }}"></label>
    <input type="hidden" name="timezone" value="{{ old('timezone', 'UTC') }}">
    <button>Publish or schedule</button>
</form>
@endif

<h2>Your queue</h2>
@forelse ($local as $p)
    <div class="card">
        <b>{{ ucfirst($p->status) }}</b> · <time datetime="{{ $p->publish_at->toIso8601String() }}">{{ $p->publish_at }} UTC</time>
        <p>{{ $p->payload['summary'] ?? '' }}</p>
        @if ($p->error) <p class="muted">{{ $p->error }}</p> @endif
        @if ($p->status === 'unknown') <p class="muted">Check “On Google” before creating it again.</p> @endif
        @if ($p->status === 'pending')
            <form method="post" action="{{ route('posts.queued', [$location, $p->id]) }}">@csrf @method('PATCH')
                <label>New time <input type="datetime-local" name="publish_at" required></label>
                <input type="hidden" name="timezone" value="UTC"><button>Reschedule</button>
            </form>
        @endif
        @if ($p->status === 'failed' && ! $location->removed_at)
            <form class="inline" method="post" action="{{ route('posts.retry', [$location, $p->id]) }}">@csrf <button>Try again</button></form>
        @endif
        @if (in_array($p->status, ['pending', 'queued', 'failed', 'unknown', 'rejected']))
            <form class="inline" method="post" action="{{ route('posts.queued', [$location, $p->id]) }}" data-confirm="Remove this post from the queue?">@csrf @method('DELETE')
                <button>{{ in_array($p->status, ['pending', 'queued']) ? 'Cancel post' : 'Dismiss' }}</button>
            </form>
        @endif
    </div>
@empty
    <p class="muted">Nothing queued yet.</p>
@endforelse

<h2>On Google</h2>
@if ($googleError)
    <p class="bad" role="alert">{{ $googleError }}</p>
@else
    @forelse ($data['localPosts'] ?? [] as $p)
        @php($url = route('posts.change', [$location, basename($p['name'])]))
        <div class="card">
            <span class="muted">{{ ucfirst(strtolower($p['topicType'] ?? '')) }} · {{ ucfirst(strtolower($p['state'] ?? '')) }} ·
                <a href="{{ route('post', [$location, basename($p['name'])]) }}">Details</a></span>
            <form method="post" action="{{ $url }}">@csrf @method('PATCH')
                <label>Text <textarea name="summary" maxlength="1500" required>{{ $p['summary'] ?? '' }}</textarea></label>
                <button>Save text</button>
            </form>
            <form class="inline" method="post" action="{{ $url }}" data-confirm="Delete this post from Google? This cannot be undone.">@csrf @method('DELETE') <button>Delete</button></form>
        </div>
    @empty
        <p class="muted">No posts on Google for this location.</p>
    @endforelse
    @isset($data['nextPageToken'])
        <a href="{{ route('posts', [$location, 'page' => $data['nextPageToken']]) }}">Next page</a>
    @endisset
@endif

<script>
(() => {
    const $ = id => document.getElementById(id);
    if (!$('type')) return;
    const update = () => {
        document.querySelectorAll('[data-for]').forEach(el => {
            const on = el.dataset.for.split(' ').includes($('type').value);
            el.hidden = !on;
            // Hidden fields are not sent.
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
    $('image').addEventListener('change', () => {
        const file = $('image').files[0];
        $('preview').hidden = !file;
        if (file) $('preview').src = URL.createObjectURL(file);
    });
    update();
})();
</script>
@endsection
