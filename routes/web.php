<?php
use App\Http\Controllers\GoogleAuthController as Auth;
use Illuminate\Support\Facades\Route;

Route::get('/', fn () => auth()->check() ? redirect()->route('dashboard') : view('home'))->name('login');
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
    Route::get('/google/connect', [Auth::class, 'connect'])->name('connect');
    Route::post('/google/disconnect', [Auth::class, 'disconnect'])->name('disconnect');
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
    Route::get('/stats', [$b, 'stats'])->name('stats');
    Route::get('/reviews/{review}', [$b, 'review'])->where('review', '[A-Za-z0-9_\-]+')->name('review');
    Route::get('/posts/{post}', [\App\Http\Controllers\PostController::class, 'detail'])->where('post', '[A-Za-z0-9_\-]+')->name('post');
});
