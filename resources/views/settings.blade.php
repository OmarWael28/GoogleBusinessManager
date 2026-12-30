@extends('layout')
@section('title', 'Settings')
@section('content')
<h1>Settings</h1>
<p>{{ auth()->user()->email }}</p>
<div class="card">
    <b>Google Business Profile: {{ auth()->user()->connection ? 'authorized' : 'not connected' }}</b><br>
    <a href="{{ route('connect') }}">{{ auth()->user()->connection ? 'Reconnect' : 'Connect' }} Google</a>
    @if (auth()->user()->connection)
        <p class="muted">Disconnecting removes the stored tokens. Posts that come due while disconnected will fail.</p>
        <form method="post" action="{{ route('disconnect') }}" data-confirm="Disconnect Google?">@csrf <button>Disconnect Google</button></form>
    @endif
</div>
@endsection
