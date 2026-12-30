<?php
namespace App\Http\Controllers;

use App\Contracts\BusinessProvider;
use App\Exceptions\ReconnectRequired;
use App\Models\AnalyticsProperty;
use App\Models\Location;
use App\Models\ScheduledPost;
use App\Support\GoogleError;
use App\Support\Stars;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class BusinessController
{
    public function __construct(protected BusinessProvider $google) {}

    protected function connection(Request $r)
    {
        $c = $r->user()->connection ?? throw new ReconnectRequired('Connect Google first.');
        if (! $c->hasBusinessAccess()) {
            throw new ReconnectRequired('Google Business Profile permission is not granted yet. Reconnect Google in Settings to enable it.');
        }

        return $c;
    }

    /** A failed action returns to the same page with the typed text kept; a failed page goes to the dashboard. */
    protected function guard(Request $r, callable $action)
    {
        try {
            return $action();
        } catch (RequestException|ConnectionException|LockTimeoutException|ReconnectRequired $e) {
            $back = $r->isMethod('get') ? redirect()->route('dashboard') : back()->withInput();

            return $back->with('error', $this->report($e));
        }
    }

    protected function report(\Throwable $e): string
    {
        logger()->warning('Google API failed', ['type' => $e::class,
            'status' => $e instanceof RequestException ? $e->response->status() : null]);

        return GoogleError::message($e);
    }

    public function index(Request $r)
    {
        $userId = $r->user()->id;

        return view('locations', [
            'locations' => Location::with('analyticsProperty')
                ->where('user_id', $userId)
                ->whereNull('removed_at')
                ->orderBy('account_title')
                ->orderBy('title')
                ->get(),
            'analyticsProperties' => AnalyticsProperty::where('user_id', $userId)
                ->whereNull('removed_at')
                ->orderBy('account_title')
                ->orderBy('title')
                ->get(),
        ]);
    }

    public function sync(Request $r)
    {
        return $this->guard($r, function () use ($r) {
            $c = $this->connection($r);
            $rows = [];
            foreach ($this->google->accounts($c) as $a) {
                foreach ($this->google->locations($c, $a['name']) as $l) {
                    $rows[$l['name']] = [
                        'account_name' => $a['name'],
                        'account_title' => $a['accountName'] ?? $a['name'],
                        'title' => $l['title'] ?? $l['name'],
                        'address' => implode(', ', array_filter([
                            ...($l['storefrontAddress']['addressLines'] ?? []),
                            $l['storefrontAddress']['locality'] ?? null,
                        ])),
                        'removed_at' => null,
                    ];
                }
            }
            DB::transaction(function () use ($r, $rows) {
                $id = $r->user()->id;
                $gone = Location::where('user_id', $id)->whereNull('removed_at')->whereNotIn('name', array_keys($rows))->pluck('id');
                Location::whereIn('id', $gone)->update(['removed_at' => now()]);
                ScheduledPost::whereIn('location_id', $gone)->whereIn('status', ['pending', 'queued'])
                    ->update(['status' => 'failed', 'error' => 'Google no longer lists this location.']);
                foreach ($rows as $name => $data) {
                    Location::updateOrCreate(['user_id' => $id, 'name' => $name], $data);
                }
            });

            return redirect()->route('locations')->with('status', count($rows)
                ? 'Loaded '.count($rows).' location(s) from Google.'
                : 'Google returned no locations for this account. Check that it manages a Business Profile.');
        });
    }

    public function reviews(Request $r, Location $location)
    {
        return $this->guard($r, function () use ($r, $location) {
            $c = $this->connection($r);
            $page = $r->query('page');
            $data = $this->google->reviews($c, $location->name, is_string($page) ? $page : null);
            $unanswered = $r->query('filter') === 'unanswered';
            if ($unanswered) {
                $data['reviews'] = array_filter($data['reviews'] ?? [], fn ($v) => empty($v['reviewReply']));
            }
            // The reviews are still useful when only the summary call fails.
            try {
                $summary = $this->google->summary($c, $location->name);
            } catch (RequestException|ConnectionException|LockTimeoutException $e) {
                $this->report($e);
                $summary = null;
            }

            return view('reviews', compact('location', 'summary', 'data', 'unanswered'));
        });
    }

    public function review(Request $r, Location $location, string $review)
    {
        return $this->guard($r, fn () => view('review', ['location' => $location,
            'v' => $this->google->review($this->connection($r), $location->name, $review)]));
    }

    public function stats(Request $r, Location $location)
    {
        return $this->guard($r, function () use ($r, $location) {
            $c = $this->connection($r);
            $counts = [5 => 0, 4 => 0, 3 => 0, 2 => 0, 1 => 0];
            $page = null;
            for ($n = 0; $n < 10; $n++) {
                $data = $this->google->reviews($c, $location->name, $page);
                foreach ($data['reviews'] ?? [] as $v) {
                    if ($stars = Stars::of($v['starRating'] ?? null)) {
                        $counts[$stars]++;
                    }
                }
                if (! $page = $data['nextPageToken'] ?? null) {
                    break;
                }
            }
            try {
                $summary = $this->google->summary($c, $location->name);
            } catch (RequestException|ConnectionException|LockTimeoutException $e) {
                $this->report($e);
                $summary = null;
            }

            return view('stats', ['location' => $location, 'counts' => $counts, 'partial' => (bool) $page, 'summary' => $summary]);
        });
    }

    public function reply(Request $r, Location $location, string $review)
    {
        $r->merge(['review_id' => $review]);
        $comment = $r->isMethod('delete') ? null : $r->validate(['comment' => ['required', 'string',
            // Google limits replies by size, so non-Latin text reaches the limit in fewer characters.
            fn ($attribute, $value, $fail) => strlen($value) > 4096 ? $fail('The reply is too long (limit 4096 bytes).') : null,
        ]])['comment'];

        return $this->guard($r, function () use ($r, $location, $review, $comment) {
            $this->google->reply($this->connection($r), $location->name, $review, $comment);

            return back()->with('status', $comment === null ? 'Reply deleted.'
                : 'Reply sent. Google reviews replies before they appear.');
        });
    }
}
