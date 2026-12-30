@php
    $stars = \App\Support\Stars::of($v['starRating'] ?? null);
    $reviewId = \Illuminate\Support\Str::afterLast($v['name'] ?? '', '/');
    $url = route('reply', [$location, $reviewId]);
    $state = $v['reviewReply']['reviewReplyState'] ?? null;
    $replyText = old('review_id') === $reviewId ? old('comment') : ($v['reviewReply']['comment'] ?? '');
@endphp
<article class="review-card">
    <div class="review-head">
        <div class="review-author">
            <strong>{{ $v['reviewer']['displayName'] ?? 'Anonymous' }}</strong>
            <span class="stars" role="img" aria-label="{{ $stars }} out of 5 stars">{{ str_repeat('★', $stars) }}{{ str_repeat('☆', 5 - $stars) }}</span>
            @if ($state === 'PENDING')
                <span class="badge warn">Reply pending</span>
            @elseif ($state === 'REJECTED')
                <span class="badge bad">Reply rejected</span>
            @elseif (isset($v['reviewReply']))
                <span class="badge ok">Replied</span>
            @else
                <span class="badge">Unanswered</span>
            @endif
        </div>
        <div style="display:flex;align-items:center;gap:.6rem">
            @isset($v['updateTime'])
                <time class="muted" style="font-size:12px" datetime="{{ $v['updateTime'] }}">{{ $v['updateTime'] }}</time>
            @endisset
            @if ($reviewId !== '' && ! request()->routeIs('review'))
                <a class="link" style="font-size:12.5px" href="{{ route('review', [$location, $reviewId]) }}">Details</a>
            @endif
        </div>
    </div>

    <p class="review-body">{{ $v['comment'] ?? '(rating only, no text)' }}</p>

    @if ($state === 'PENDING')
        <div class="alert warn">Your reply is waiting for Google’s review.</div>
    @endif
    @if ($state === 'REJECTED')
        <div class="alert bad">Google rejected this reply ({{ str_replace('_', ' ', strtolower($v['reviewReply']['policyViolation'] ?? 'no reason given')) }}). Edit it and save again.</div>
    @endif

    <div class="reply-box">
        <form method="post" action="{{ $url }}">@csrf @method('PUT')
            <input type="hidden" name="review_id" value="{{ $reviewId }}">
            <label class="field">Your public reply
                <textarea name="comment" maxlength="4096" required>{{ $replyText }}</textarea>
            </label>
            <div class="reply-actions">
                <button class="btn-sm">{{ isset($v['reviewReply']) ? 'Update reply' : 'Send reply' }}</button>
            </div>
        </form>
        @isset($v['reviewReply'])
            <form class="inline" style="margin-top:.5rem" method="post" action="{{ $url }}" data-confirm="Delete this reply from Google?">@csrf @method('DELETE')
                <button class="danger btn-sm">Delete reply</button>
            </form>
        @endisset
    </div>
</article>
