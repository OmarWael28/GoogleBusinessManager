<?php
namespace App\Providers;

use App\Contracts\BusinessProvider;
use App\Services\GooglePosts;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(BusinessProvider::class, GooglePosts::class);
    }
}
