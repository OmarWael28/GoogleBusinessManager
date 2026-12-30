<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>@yield('title') · Business Manager</title>
<script>
(() => {
    const t = localStorage.getItem('gbm-theme');
    if (t === 'light' || t === 'dark') document.documentElement.dataset.theme = t;
})();
</script>
<link rel="stylesheet" href="{{ asset('app.css') }}?v={{ filemtime(public_path('app.css')) }}">
</head>
<body>
@auth
@php
    $user = auth()->user();
    $initials = collect(explode(' ', trim($user->name ?: $user->email)))->filter()->take(2)->map(fn ($w) => mb_strtoupper(mb_substr($w, 0, 1)))->implode('');
@endphp
<div class="shell">
    <aside class="sidebar" aria-label="Main navigation">
        <a class="sidebar-brand" href="{{ route('dashboard') }}">
            <span class="brand-mark" aria-hidden="true">
                <svg width="14" height="14" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.8">
                    <rect x="2" y="2" width="5" height="5" rx="1"/>
                    <rect x="9" y="2" width="5" height="5" rx="1"/>
                    <rect x="2" y="9" width="5" height="5" rx="1"/>
                    <path d="M9 11.5h5M11.5 9v5"/>
                </svg>
            </span>
            <span>Business Manager</span>
        </a>

        <nav class="sidebar-nav">
            <div class="nav-section">Workspace</div>
            <a class="nav-item" href="{{ route('dashboard') }}" @if (request()->routeIs('dashboard')) aria-current="page" @endif>
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="7" height="9" rx="1"/><rect x="14" y="3" width="7" height="5" rx="1"/><rect x="14" y="12" width="7" height="9" rx="1"/><rect x="3" y="16" width="7" height="5" rx="1"/></svg>
                <span>Dashboard</span>
            </a>

            <div class="nav-section">Google Profiles</div>
            <a class="nav-item" href="{{ route('locations') }}" @if (request()->routeIs('locations', 'reviews', 'review', 'stats', 'posts', 'post', 'performance', 'keywords')) aria-current="page" @endif>
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><path d="M20 10c0 6-8 12-8 12s-8-6-8-12a8 8 0 0 1 16 0Z"/><circle cx="12" cy="10" r="3"/></svg>
                <span>Locations</span>
            </a>
            <a class="nav-item" href="{{ route('analytics') }}" @if (request()->routeIs('analytics', 'analytics.*')) aria-current="page" @endif>
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><path d="M3 3v18h18"/><path d="m19 9-5 5-4-4-3 3"/></svg>
                <span>Analytics</span>
            </a>

            <div class="nav-section">Assets &amp; System</div>
            <a class="nav-item" href="{{ route('media') }}" @if (request()->routeIs('media')) aria-current="page" @endif>
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="18" height="18" rx="2"/><circle cx="9" cy="9" r="2"/><path d="m21 15-3.086-3.086a2 2 0 0 0-2.828 0L6 21"/></svg>
                <span>Images</span>
            </a>
            <a class="nav-item" href="{{ route('settings') }}" @if (request()->routeIs('settings')) aria-current="page" @endif>
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 1 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 1 1-4 0v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 1 1-2.83-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 1 1 0-4h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 1 1 2.83-2.83l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 1 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 1 1 2.83 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9c.26.6.85 1 1.51 1H21a2 2 0 1 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1z"/></svg>
                <span>Settings</span>
            </a>
        </nav>

        <div class="sidebar-footer">
            <div class="user-chip">
                <div class="avatar">
                    @if ($user->avatar)
                        <img src="{{ $user->avatar }}" alt="" referrerpolicy="no-referrer">
                    @else
                        {{ $initials }}
                    @endif
                </div>
                <div class="user-meta">
                    <div class="user-name">{{ $user->name }}</div>
                    <div class="user-email">{{ $user->email }}</div>
                </div>
            </div>
            <div class="sidebar-actions">
                <button type="button" class="icon-btn" id="theme-toggle" title="Toggle light/dark theme" aria-label="Toggle theme">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.93 4.93l1.41 1.41M17.66 17.66l1.41 1.41M2 12h2M20 12h2M6.34 17.66l-1.41 1.41M19.07 4.93l-1.41 1.41"/></svg>
                </button>
                <form method="post" action="{{ route('logout') }}">@csrf
                    <button class="ghost btn-sm">Log out</button>
                </form>
            </div>
        </div>
    </aside>

    <div class="scrim" id="scrim"></div>

    <div class="workspace">
        <header class="topbar">
            <div class="topbar-left">
                <button type="button" class="icon-btn menu-btn" id="menu-btn" aria-label="Open menu">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M4 6h16M4 12h16M4 18h16"/></svg>
                </button>
                <span class="topbar-title">@yield('title')</span>
            </div>
            <div class="topbar-right">
                @if (config('google.demo') && app()->isLocal())
                    <span class="badge info" role="note" title="Displaying local mock Google Business Profile & GA4 data"><span class="dot"></span>Demo data</span>
                @endif
                @yield('topbar-right')
            </div>
        </header>

        <main class="content">
            @if (session('status')) <div class="alert ok" role="status">{{ session('status') }}</div> @endif
            @if (session('error')) <div class="alert bad" role="alert">{{ session('error') }}</div> @endif
            @foreach ($errors->all() as $e) <div class="alert bad" role="alert">{{ $e }}</div> @endforeach
            @yield('content')
        </main>
    </div>
</div>
@else
<main class="guest-shell">
    @if (session('status')) <div class="alert ok" role="status" style="width:100%;max-width:400px">{{ session('status') }}</div> @endif
    @if (session('error')) <div class="alert bad" role="alert" style="width:100%;max-width:400px">{{ session('error') }}</div> @endif
    @foreach ($errors->all() as $e) <div class="alert bad" role="alert" style="width:100%;max-width:400px">{{ $e }}</div> @endforeach
    @yield('content')
</main>
@endauth

<script>
// Confirm destructive actions, prevent double submits, localize timestamps, handle theme/drawer & SVG chart tooltips.
document.addEventListener('submit', e => {
    const f = e.target;
    if (f.dataset.confirm && !confirm(f.dataset.confirm)) return e.preventDefault();
    if (f.dataset.sent) return e.preventDefault();
    f.dataset.sent = '1';
});
addEventListener('pageshow', () => document.querySelectorAll('form').forEach(f => delete f.dataset.sent));

const zone = Intl.DateTimeFormat().resolvedOptions().timeZone;
document.querySelectorAll('input[name=timezone]').forEach(i => i.value = zone);
document.querySelectorAll('time[datetime]').forEach(t => {
    const d = new Date(t.dateTime);
    if (!Number.isNaN(d.getTime())) t.textContent = d.toLocaleString(undefined, { dateStyle: 'medium', timeStyle: 'short' });
});

const toggleTheme = () => {
    const root = document.documentElement;
    const isDark = root.dataset.theme === 'dark' || (!root.dataset.theme && matchMedia('(prefers-color-scheme: dark)').matches);
    const next = isDark ? 'light' : 'dark';
    root.dataset.theme = next;
    localStorage.setItem('gbm-theme', next);
};
document.getElementById('theme-toggle')?.addEventListener('click', toggleTheme);

const toggleNav = () => document.body.classList.toggle('nav-open');
document.getElementById('menu-btn')?.addEventListener('click', toggleNav);
document.getElementById('scrim')?.addEventListener('click', () => document.body.classList.remove('nav-open'));

// Interactive hover cursor & tooltip for inline SVG time-series charts.
document.querySelectorAll('[data-chart]').forEach(wrap => {
    const tip = wrap.querySelector('.chart-tooltip');
    const cursor = wrap.querySelector('.chart-cursor');
    const dot = wrap.querySelector('.chart-dot');
    const svg = wrap.querySelector('svg');
    if (!tip || !cursor || !dot || !svg) return;
    wrap.querySelectorAll('[data-pt]').forEach(hit => {
        hit.addEventListener('mouseenter', () => {
            const { x, y, label, primary, secondary } = hit.dataset;
            cursor.setAttribute('x1', x);
            cursor.setAttribute('x2', x);
            cursor.hidden = false;
            dot.setAttribute('cx', x);
            dot.setAttribute('cy', y);
            dot.hidden = false;
            tip.innerHTML = '<strong>' + label + '</strong><br>' + primary + (secondary ? '<br>' + secondary : '');
            tip.hidden = false;
            const rect = svg.getBoundingClientRect();
            const px = (parseFloat(x) / 800) * rect.width;
            const left = Math.min(Math.max(8, px - tip.offsetWidth / 2), Math.max(8, rect.width - tip.offsetWidth - 8));
            tip.style.left = left + 'px';
        });
    });
    wrap.addEventListener('mouseleave', () => {
        tip.hidden = true;
        cursor.hidden = true;
        dot.hidden = true;
    });
});
</script>
</body>
</html>
