<?php
namespace App\Providers;

use App\Contracts\AnalyticsProvider;
use App\Contracts\BusinessProvider;
use App\Services\DemoGoogleProvider;
use App\Services\GoogleAnalytics;
use App\Services\GooglePosts;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $demo = config('google.demo') && $this->app->isLocal();

        $this->app->bind(BusinessProvider::class, $demo ? DemoGoogleProvider::class : GooglePosts::class);
        $this->app->bind(AnalyticsProvider::class, $demo ? DemoGoogleProvider::class : GoogleAnalytics::class);
    }
}
