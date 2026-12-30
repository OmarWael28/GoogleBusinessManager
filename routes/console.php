<?php
use App\Jobs\PublishPost;
use App\Jobs\ReconcilePost;
use App\Models\Media;
use App\Models\ScheduledPost;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schedule;

Schedule::call(function () {
    // Lets the dashboard warn when this scheduler is not running.
    Cache::put('scheduler-heartbeat', now()->timestamp, now()->addDay());

    // A queued job that was lost (queue cleared, worker down) is sent again. The job claims atomically.
    ScheduledPost::where('status', 'queued')->where('updated_at', '<', now()->subMinutes(15))->get()
        ->each(function (ScheduledPost $post) {
            $post->touch();
            PublishPost::dispatch($post->id);
        });

    ScheduledPost::where('status', 'pending')->where('publish_at', '<=', now())->pluck('id')->each(function ($id) {
        if (ScheduledPost::whereKey($id)->where('status', 'pending')->update(['status' => 'queued'])) {
            PublishPost::dispatch($id);
        }
    });
})->everyMinute();

// Uncertain posts are looked up on Google, never resent.
Schedule::call(fn () => ScheduledPost::where('status', 'unknown')->where('updated_at', '>', now()->subDays(2))->pluck('id')
    ->each(fn ($id) => ReconcilePost::dispatch($id)))->everyTenMinutes();

// A worker that died mid-publish may or may not have posted: mark uncertain, never resend.
Schedule::call(fn () => ScheduledPost::where('status', 'publishing')->where('updated_at', '<', now()->subMinutes(15))
    ->update(['status' => 'unknown', 'error' => 'The worker stopped while publishing. The post may be live.']))->everyFiveMinutes();

// Images older than a day that no waiting or attempted post needs.
Schedule::call(fn () => Media::whereNull('locked_at')->where('created_at', '<', now()->subDay())
    ->get()->each->remove())->daily();
