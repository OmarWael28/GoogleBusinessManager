<?php
use App\Http\Controllers\GoogleAuthController as Auth;
use Illuminate\Support\Facades\Route;

Route::get('/', fn () => auth()->check() ? redirect()->route('dashboard') : view('home'))->name('login');
if (config('google.demo') && app()->isLocal()) {
    Route::get('/demo-login', function (\Illuminate\Http\Request $request) {
        (new \Database\Seeders\DemoSeeder)->run();
        $user = \App\Models\User::where('google_sub', 'demo-user-001')->firstOrFail();
        \Illuminate\Support\Facades\Auth::login($user);
        $request->session()->regenerate();

        return redirect()->route('dashboard')->with('status', 'Signed into Demo Mode with sample Google Business Profile & GA4 data.');
    })->name('demo.login');
}
Route::middleware('throttle:20,1')->group(function () {
    Route::get('/auth/google', [Auth::class, 'redirect'])->name('google');
    Route::get('/auth/google/callback', [Auth::class, 'callback']);
});
Route::middleware('auth')->group(function () {
    Route::controller(\App\Http\Controllers\AccountController::class)->group(function () {
        Route::get('/dashboard', 'dashboard')->name('dashboard');
        Route::view('/settings', 'settings')->name('settings');
        Route::get('/media', 'media')->name('media');
        Route::delete('/media/{media}', 'destroy')->can('delete', 'media')->name('media.destroy');
    });
    Route::middleware('throttle:20,1')->group(function () {
        Route::get('/google/connect', [Auth::class, 'connect'])->name('connect');
        Route::post('/google/disconnect', [Auth::class, 'disconnect'])->name('disconnect');
    });
    Route::post('/logout', [Auth::class, 'logout'])->name('logout');
});

Route::middleware(['auth', 'throttle:60,1'])->controller(\App\Http\Controllers\BusinessController::class)->group(function () {
    Route::get('/locations', 'index')->name('locations');
    Route::post('/locations/sync', 'sync')->name('sync');
    Route::get('/locations/{location}/reviews', 'reviews')->can('view', 'location')->name('reviews');
    Route::match(['put', 'delete'], '/locations/{location}/reviews/{review}/reply', 'reply')
        ->where('review', '[A-Za-z0-9_\-]+')->can('view', 'location')->name('reply');
});

Route::middleware(['auth', 'throttle:60,1'])->controller(\App\Http\Controllers\PostController::class)->group(function () {
    Route::get('/locations/{location}/posts', 'show')->can('view', 'location')->name('posts');
    Route::post('/locations/{location}/posts', 'store')->can('view', 'location')->name('posts.store');
    Route::post('/locations/{location}/queued/{scheduled}/retry', 'retry')->whereNumber('scheduled')->can('update', 'scheduled')->can('view', 'location')->name('posts.retry');
    Route::match(['patch', 'delete'], '/locations/{location}/queued/{scheduled}', 'queued')->whereNumber('scheduled')->can('update', 'scheduled')->can('view', 'location')->name('posts.queued');
    Route::match(['patch', 'delete'], '/locations/{location}/posts/{post}', 'change')
        ->where('post', '[A-Za-z0-9_\-]+')->can('view', 'location')->name('posts.change');
});

Route::middleware(['auth', 'throttle:30,1', 'can:view,location'])->prefix('/locations/{location}')->group(function () {
    $b = \App\Http\Controllers\BusinessController::class;
    $p = \App\Http\Controllers\PerformanceController::class;
    Route::get('/stats', [$b, 'stats'])->name('stats');
    Route::get('/performance', [$p, 'metrics'])->name('performance');
    Route::get('/keywords', [$p, 'keywords'])->name('keywords');
    Route::get('/reviews/{review}', [$b, 'review'])->where('review', '[A-Za-z0-9_\-]+')->name('review');
    Route::get('/posts/{post}', [\App\Http\Controllers\PostController::class, 'detail'])->where('post', '[A-Za-z0-9_\-]+')->name('post');
});

Route::middleware(['auth', 'throttle:60,1'])->controller(\App\Http\Controllers\AnalyticsController::class)->group(function () {
    Route::get('/analytics', 'index')->name('analytics');
    Route::post('/analytics/sync', 'sync')->name('analytics.sync');
    Route::patch('/locations/{location}/analytics-property', 'linkLocation')->can('view', 'location')->name('locations.analytics');
});

Route::middleware(['auth', 'throttle:30,1'])->get('/analytics/{property}', [\App\Http\Controllers\AnalyticsController::class, 'show'])
    ->can('view', 'property')->name('analytics.show');
