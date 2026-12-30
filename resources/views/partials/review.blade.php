@php
    $stars = \App\Support\Stars::of($v['starRating'] ?? null);
    $url = route('reply', [$location, basename($v['name'])]);
    $state = $v['reviewReply']['reviewReplyState'] ?? null;
@endphp
<div class="card">
    <b>{{ $v['reviewer']['displayName'] ?? 'Anonymous' }}</b>
    <span class="stars" role="img" aria-label="{{ $stars }} out of 5 stars">{{ str_repeat('★', $stars) }}{{ str_repeat('☆', 5 - $stars) }}</span>
    @isset($v['updateTime']) <time class="muted" datetime="{{ $v['updateTime'] }}">{{ $v['updateTime'] }}</time> @endisset
    <p>{{ $v['comment'] ?? '(rating only, no text)' }}</p>
    @if ($state === 'PENDING') <p class="muted">Your reply is waiting for Google’s review.</p> @endif
    @if ($state === 'REJECTED') <p class="bad">Google rejected this reply ({{ str_replace('_', ' ', strtolower($v['reviewReply']['policyViolation'] ?? 'no reason given')) }}). Edit it and save again.</p> @endif
    <form method="post" action="{{ $url }}">@csrf @method('PUT')
        <label>Your public reply
            <textarea name="comment" maxlength="4096" required>{{ $v['reviewReply']['comment'] ?? '' }}</textarea></label>
        <button>{{ isset($v['reviewReply']) ? 'Update reply' : 'Send reply' }}</button>
    </form>
    @isset($v['reviewReply'])
        <form class="inline" method="post" action="{{ $url }}" data-confirm="Delete this reply from Google?">@csrf @method('DELETE') <button>Delete reply</button></form>
    @endisset
</div>
