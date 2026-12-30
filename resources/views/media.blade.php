@extends('layout')
@section('title', 'Images')
@section('content')
<div class="page-head">
    <div>
        <h1>Uploaded Images</h1>
        <p class="page-sub">Sanitized copies stored for Google Posts. Images tied to waiting, failed, or published posts are automatically retained.</p>
    </div>
</div>

@if ($items->isEmpty())
    <div class="panel">
        <div class="empty-state">
            <strong>No images uploaded yet</strong>
            Attach a JPG or PNG photo when creating a post on any location.
        </div>
    </div>
@else
    <div class="media-grid">
        @foreach ($items as $m)
            <div class="media-card">
                <div class="media-thumb">
                    <img src="{{ asset('storage/'.$m->path) }}" alt="Uploaded {{ $m->created_at->toDateString() }}">
                </div>
                <div class="media-foot">
                    <div>
                        <div class="mono" style="font-size:11.5px;color:var(--muted)">{{ $m->created_at->toDateString() }}</div>
                        @if ($m->locked_at)
                            <span class="badge ok" style="margin-top:.25rem">Used in publishing, kept.</span>
                        @elseif (! empty($inUse[$m->path]))
                            <span class="badge warn" style="margin-top:.25rem">Used by a queued or failed post, kept.</span>
                        @endif
                    </div>
                    @if (! $m->locked_at && empty($inUse[$m->path]))
                        <form method="post" action="{{ route('media.destroy', $m) }}" data-confirm="Delete this image?">@csrf @method('DELETE')
                            <button class="danger btn-sm">Delete</button>
                        </form>
                    @endif
                </div>
            </div>
        @endforeach
    </div>

    @if ($items->previousPageUrl() || $items->nextPageUrl())
        <div class="pagination-bar">
            <div>@if ($items->previousPageUrl()) <a class="btn ghost btn-sm" href="{{ $items->previousPageUrl() }}">← Newer</a> @endif</div>
            <div>@if ($items->nextPageUrl()) <a class="btn ghost btn-sm" href="{{ $items->nextPageUrl() }}">Older →</a> @endif</div>
        </div>
    @endif
@endif
@endsection
