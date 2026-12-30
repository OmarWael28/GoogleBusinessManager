@extends('layout')
@section('title', auth()->check() ? 'Dashboard' : 'Sign in')
@section('content')
@guest
    <div class="signin">
        <p class="stars" aria-hidden="true">★★★★★</p>
        <h1>Google Business Manager</h1>
        <p>Reply to reviews and publish posts on your Google Business Profiles.</p>
        <p><a class="button" href="{{ route('google') }}">Continue with Google</a></p>
    </div>
@else
    <h1>Dashboard</h1>
    <p class="muted">Signed in as {{ auth()->user()->name }} ({{ auth()->user()->email }})</p>
    @if ($schedulerDown) <p class="bad" role="alert">Posts are waiting but the scheduler is not running. Start <code>php artisan schedule:work</code>.</p> @endif
    @if ($workerDown) <p class="bad" role="alert">Posts are stuck in the queue. Start <code>php artisan queue:work</code>.</p> @endif

    @if (! auth()->user()->connection)
        <div class="card"><b>Next step:</b> <a href="{{ route('connect') }}">authorize access to Google Business Profile</a>.</div>
    @elseif (! $locations)
        <div class="card"><b>Next step:</b> <a href="{{ route('locations') }}">load your locations from Google</a>.</div>
    @else
        <div class="card"><a href="{{ route('locations') }}">{{ $locations }} location(s)</a>: open one to answer reviews or create a post.</div>
    @endif

    <h2>Posts</h2>
    @if ($counts->isEmpty())
        <p class="muted">No posts yet.</p>
    @else
        <dl class="tally">
            @foreach ($counts as $status => $total)
                <div><dt>{{ ucfirst($status) }}</dt><dd>{{ $total }}</dd></div>
            @endforeach
        </dl>
    @endif

    @if ($attention->isNotEmpty())
        <h2>Needs attention</h2>
        @foreach ($attention as $p)
            <div class="card">
                <a href="{{ route('posts', $p->location_id) }}">{{ \Illuminate\Support\Str::limit($p->payload['summary'] ?? '', 60) }}</a><br>
                <span class="muted">{{ ucfirst($p->status) }}. {{ $p->error }}</span>
            </div>
        @endforeach
    @endif
@endguest
@endsection
