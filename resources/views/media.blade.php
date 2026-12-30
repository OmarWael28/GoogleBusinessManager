@extends('layout')
@section('title', 'Images')
@section('content')
<h1>Uploaded images</h1>
<p class="muted">Copies stored by this application. Images used by a waiting or published post are kept.</p>
@forelse ($items as $m)
    <div class="card">
        <img src="{{ asset('storage/'.$m->path) }}" alt="Uploaded {{ $m->created_at->toDateString() }}">
        @if ($m->locked_at) <span class="muted">Used in publishing, kept.</span>
        @else <form method="post" action="{{ route('media.destroy', $m) }}" data-confirm="Delete this image?">@csrf @method('DELETE') <button>Delete</button></form> @endif
    </div>
@empty
    <p>No images yet. Add a photo when you create a post.</p>
@endforelse
<p>
    @if ($items->previousPageUrl()) <a href="{{ $items->previousPageUrl() }}">Newer</a> @endif
    @if ($items->nextPageUrl()) <a href="{{ $items->nextPageUrl() }}">Older</a> @endif
</p>
@endsection
