<nav class="tabs" aria-label="Location sections">
    <a href="{{ route('performance', $location) }}" @if (request()->routeIs('performance')) aria-current="page" @endif>
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M3 3v18h18"/><path d="m19 9-5 5-4-4-3 3"/></svg>
        Performance
    </a>
    <a href="{{ route('keywords', $location) }}" @if (request()->routeIs('keywords')) aria-current="page" @endif>
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/></svg>
        Keywords
    </a>
    <a href="{{ route('reviews', $location) }}" @if (request()->routeIs('reviews', 'review', 'stats')) aria-current="page" @endif>
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg>
        Reviews
    </a>
    <a href="{{ route('posts', $location) }}" @if (request()->routeIs('posts', 'post')) aria-current="page" @endif>
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M12 20h9"/><path d="M16.5 3.5a2.12 2.12 0 0 1 3 3L7 19l-4 1 1-4Z"/></svg>
        Posts
    </a>
    @if ($location->analyticsProperty && ! $location->analyticsProperty->removed_at)
        <a href="{{ route('analytics.show', $location->analyticsProperty) }}">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"/><polyline points="15 3 21 3 21 9"/><line x1="10" y1="14" x2="21" y2="3"/></svg>
            Website Analytics
        </a>
    @endif
</nav>
