<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>@yield('title') · Google Business Manager</title>
<link rel="stylesheet" href="{{ asset('app.css') }}?v={{ filemtime(public_path('app.css')) }}">
</head>
<body>
@auth
<nav aria-label="Main">
    <span class="brand">Business Manager</span>
    @foreach (['dashboard' => 'Dashboard', 'locations' => 'Locations', 'media' => 'Images', 'settings' => 'Settings'] as $name => $label)
        <a href="{{ route($name) }}" @if (request()->routeIs($name)) aria-current="page" @endif>{{ $label }}</a>
    @endforeach
    <form method="post" action="{{ route('logout') }}">@csrf <button>Log out</button></form>
</nav>
@endauth
<main>
@if (session('status')) <p class="ok" role="status">{{ session('status') }}</p> @endif
@if (session('error')) <p class="bad" role="alert">{{ session('error') }}</p> @endif
@foreach ($errors->all() as $e) <p class="bad" role="alert">{{ $e }}</p> @endforeach
@yield('content')
</main>
<script>
// Ask before anything destructive, block double submits, and show times in the viewer's zone.
document.addEventListener('submit', e => {
    const f = e.target;
    if (f.dataset.confirm && !confirm(f.dataset.confirm)) return e.preventDefault();
    if (f.dataset.sent) return e.preventDefault();
    f.dataset.sent = '1';
});
addEventListener('pageshow', () => document.querySelectorAll('form').forEach(f => delete f.dataset.sent));
const zone = Intl.DateTimeFormat().resolvedOptions().timeZone;
document.querySelectorAll('input[name=timezone]').forEach(i => i.value = zone);
document.querySelectorAll('time[datetime]').forEach(t => t.textContent = new Date(t.dateTime).toLocaleString());
</script>
</body>
</html>
