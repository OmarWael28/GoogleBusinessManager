<?php
namespace App\Http\Controllers;

use App\Models\AnalyticsProperty;
use App\Models\Location;
use App\Models\Media;
use App\Models\ScheduledPost;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

class AccountController
{
    public function dashboard(Request $r)
    {
        $id = $r->user()->id;
        $counts = ScheduledPost::where('user_id', $id)->selectRaw('status, count(*) total')->groupBy('status')->pluck('total', 'status');
        $waiting = $counts->only(['pending', 'queued'])->sum();

        return view('home', [
            'locations' => Location::where('user_id', $id)->whereNull('removed_at')->count(),
            'locationList' => Location::with('analyticsProperty')->where('user_id', $id)->whereNull('removed_at')
                ->orderBy('title')->limit(5)->get(),
            'analyticsProperties' => AnalyticsProperty::where('user_id', $id)->whereNull('removed_at')->count(),
            'propertyList' => AnalyticsProperty::where('user_id', $id)->whereNull('removed_at')
                ->orderBy('title')->limit(5)->get(),
            'counts' => $counts,
            'attention' => ScheduledPost::where('user_id', $id)->whereIn('status', ['failed', 'unknown', 'rejected'])
                ->latest('updated_at')->limit(5)->get(),
            'schedulerDown' => $waiting && (int) Cache::get('scheduler-heartbeat') < now()->subMinutes(3)->timestamp,
            'workerDown' => ScheduledPost::where('user_id', $id)->where('status', 'queued')
                ->where('publish_at', '<', now()->subMinutes(5))->exists(),
        ]);
    }

    public function media(Request $r)
    {
        $userId = $r->user()->id;

        return view('media', [
            'items' => Media::where('user_id', $userId)->latest()->paginate(20),
            'inUse' => Media::activePathsForUser($userId),
        ]);
    }

    public function destroy(Media $media)
    {
        return $media->remove()
            ? back()->with('status', 'Image deleted.')
            : back()->with('error', 'This image belongs to a waiting or published post, so it was kept.');
    }
}
