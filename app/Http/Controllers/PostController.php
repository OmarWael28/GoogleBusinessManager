<?php
namespace App\Http\Controllers;

use App\Models\Location;
use App\Models\ScheduledPost;
use App\Exceptions\ReconnectRequired;
use App\Jobs\PublishPost;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Carbon;

class PostController extends BusinessController
{
    public function show(Request $r, Location $location)
    {
        // Google being unavailable must not hide the queue: waiting posts still need to be cancellable.
        $data = [];
        $googleError = null;
        try {
            $data = $this->google->list($this->connection($r), $location, $r->string('page')->value() ?: null);
        } catch (RequestException|ConnectionException|LockTimeoutException|ReconnectRequired $e) {
            $googleError = $this->report($e);
        }

        return view('posts', [
            'location' => $location,
            'data' => $data,
            'googleError' => $googleError,
            'local' => ScheduledPost::where('location_id', $location->id)->latest('id')->limit(20)->get(),
        ]);
    }

    public function detail(Request $r, Location $location, string $post)
    {
        return $this->guard($r, fn () => view('post', ['location' => $location,
            'post' => $this->google->post($this->connection($r), $location, $post)]));
    }

    public function store(Request $r, Location $location)
    {
        if (! $r->user()->connection?->hasBusinessAccess()) {
            return redirect()->route('dashboard')->with('error', 'Connect Google first.');
        }
        abort_if($location->removed_at, 404);
        $v = $r->validate([
            'summary' => 'required|string|max:1500',
            'action' => 'exclude_if:type,OFFER|nullable|in:BOOK,ORDER,SHOP,LEARN_MORE,SIGN_UP,CALL',
            'url' => 'exclude_if:type,OFFER|nullable|url:https|required_if:action,BOOK,ORDER,SHOP,LEARN_MORE,SIGN_UP',
            'image' => 'nullable|image|mimes:jpg,jpeg,png|max:5120|dimensions:min_width=250,min_height=250',
            'publish_at' => ['nullable', 'date', $this->inFuture($r)],
            'timezone' => 'required|timezone',
            'form_id' => 'nullable|uuid',
            'type' => 'required|in:STANDARD,EVENT,OFFER',
            'title' => 'nullable|string|max:58|required_unless:type,STANDARD',
            'start' => 'nullable|date|required_unless:type,STANDARD',
            'end' => 'nullable|date|after_or_equal:start|required_unless:type,STANDARD',
            'coupon' => 'nullable|string|max:58',
        ], [
            'image.uploaded' => 'The image did not upload. PHP is probably limiting uploads: set upload_max_filesize and post_max_size to at least 6M in php.ini.',
        ]);
        $payload = ['languageCode' => 'en', 'topicType' => $v['type'], 'summary' => $v['summary']];
        if ($v['type'] !== 'STANDARD') {
            $day = fn (string $d) => array_combine(['year', 'month', 'day'], array_map('intval', explode('-', Carbon::parse($d)->format('Y-m-d'))));
            $payload['event'] = ['title' => $v['title'], 'schedule' => ['startDate' => $day($v['start']), 'endDate' => $day($v['end'])]];
        }
        if ($v['type'] === 'OFFER' && ! empty($v['coupon'])) {
            $payload['offer'] = ['couponCode' => $v['coupon']];
        }
        if ($v['type'] !== 'OFFER' && ! empty($v['action'])) {
            $payload['callToAction'] = array_filter(['actionType' => $v['action'],
                'url' => $v['action'] === 'CALL' ? null : ($v['url'] ?? null)]);
        }
        // A double click or a resubmitted form must not publish the same post twice.
        $once = isset($v['form_id']) ? "post-form:{$r->user()->id}:{$v['form_id']}" : null;
        if ($once && Cache::has($once)) {
            return redirect()->route('posts', $location)->with('status', 'This post was already submitted.');
        }
        $upload = null;
        $base = rtrim((string) config('google.media_url'), '/');
        if ($r->hasFile('image')) {
            if (! str_starts_with($base, 'https://')) {
                return back()->withInput()->withErrors(['image' => 'Images need PUBLIC_MEDIA_URL set to a public HTTPS address.']);
            }
            try {
                $upload = app(\App\Services\ImageSanitizer::class)->clean($r->file('image')->getRealPath());
            } catch (\InvalidArgumentException $e) {
                return back()->withInput()->withErrors(['image' => $e->getMessage()]);
            }
        }
        $at = empty($v['publish_at']) ? now() : Carbon::parse($v['publish_at'], $v['timezone'])->utc();
        // Native scheduling: send now and let Google publish at scheduledTime.
        if (config('google.native_scheduling') && $at->isFuture()) {
            $payload['scheduledTime'] = $at->toIso8601ZuluString();
            $at = now();
        }
        if ($once && ! Cache::add($once, true, now()->addDay())) {
            return redirect()->route('posts', $location)->with('status', 'This post was already submitted.');
        }
        if ($upload !== null) {
            [$bytes, $ext] = $upload;
            $path = 'posts/'.\Illuminate\Support\Str::random(40).".$ext";
            if (! \Illuminate\Support\Facades\Storage::disk('public')->put($path, $bytes)) {
                if ($once) {
                    Cache::forget($once);
                }

                return back()->withInput()->withErrors(['image' => 'Could not save the uploaded image. Check storage permissions and disk space.']);
            }
            \App\Models\Media::create(['user_id' => $r->user()->id, 'path' => $path]);
            $payload['media'] = [['mediaFormat' => 'PHOTO', 'sourceUrl' => "$base/storage/$path"]];
        }
        // Due now: hand it to the queue worker directly instead of waiting for the next scheduler minute.
        $now = ! $at->isFuture();
        $post = ScheduledPost::create([
            'user_id' => $r->user()->id,
            'location_id' => $location->id,
            'payload' => $payload,
            'publish_at' => $at,
            'status' => $now ? 'queued' : 'pending',
        ]);
        if ($now) {
            PublishPost::dispatch($post->id);
        }

        return redirect()->route('posts', $location)->with('status',
            $now ? 'Post sent to the publishing queue. Refresh to see the result.' : 'Post scheduled.');
    }

    public function queued(Request $r, Location $location, ScheduledPost $scheduled)
    {
        abort_unless($scheduled->location_id === $location->id, 404);
        abort_if($r->isMethod('patch') && $location->removed_at, 404);
        $query = ScheduledPost::where(['id' => $scheduled->id, 'location_id' => $location->id, 'user_id' => $r->user()->id]);
        if ($r->isMethod('patch')) {
            $v = $r->validate(['publish_at' => ['required', 'date', $this->inFuture($r)], 'timezone' => 'required|timezone']);
            $done = $query->where('status', 'pending')->update(['attempts' => 0, 'error' => null,
                'publish_at' => Carbon::parse($v['publish_at'], $v['timezone'])->utc()]);

            return back()->with($done ? 'status' : 'error', $done ? 'Post rescheduled.' : 'That post can no longer be changed.');
        }
        // Cancel a waiting post, or clear a finished problem from the dashboard. A job only claims "queued" rows.
        $done = (clone $query)->whereIn('status', ['pending', 'queued'])->update(['status' => 'cancelled'])
            ?: $query->whereIn('status', ['failed', 'unknown', 'rejected'])->update(['status' => 'dismissed']);

        return back()->with($done ? 'status' : 'error', $done ? 'Removed from the queue.' : 'That post can no longer be changed.');
    }

    /** Only "failed" is offered: Google definitely did not accept those, so resending cannot duplicate. */
    public function retry(Request $r, Location $location, ScheduledPost $scheduled)
    {
        abort_unless($scheduled->location_id === $location->id, 404);
        abort_if($location->removed_at, 404);
        if (! $r->user()->connection?->hasBusinessAccess()) {
            return redirect()->route('dashboard')->with('error', 'Connect Google first.');
        }
        $done = ScheduledPost::where(['id' => $scheduled->id, 'location_id' => $location->id, 'user_id' => $r->user()->id])
            ->where('status', 'failed')
            ->update(['status' => 'queued', 'attempts' => 0, 'error' => null, 'publish_at' => now()]);
        if ($done) {
            PublishPost::dispatch($scheduled->id);
        }

        return back()->with($done ? 'status' : 'error', $done ? 'Trying again.' : 'That post cannot be retried.');
    }

    public function change(Request $r, Location $location, string $post)
    {
        $summary = $r->isMethod('delete') ? null
            : $r->validate(['summary' => 'required|string|max:1500'])['summary'];

        return $this->guard($r, function () use ($r, $location, $post, $summary) {
            $c = $this->connection($r);
            $summary === null ? $this->google->delete($c, $location, $post) : $this->google->update($c, $location, $post, $summary);
            if ($summary === null) {
                ScheduledPost::where('location_id', $location->id)
                    ->where('google_name', "{$location->account_name}/{$location->name}/localPosts/$post")
                    ->update(['status' => 'deleted']);
            }

            return back()->with('status', $summary === null ? 'Post deleted from Google.' : 'Post text updated on Google.');
        });
    }

    private function inFuture(Request $r): \Closure
    {
        return function (string $attribute, mixed $value, \Closure $fail) use ($r) {
            $zone = $r->input('timezone');
            if (is_string($value) && strtotime($value) !== false && in_array($zone, timezone_identifiers_list(\DateTimeZone::ALL_WITH_BC), true)
                && ! Carbon::parse($value, $zone)->isFuture()) {
                $fail('The publish time is in the past. Choose a later time, or leave it empty to publish now.');
            }
        };
    }
}
