<?php
namespace App\Support;

use App\Exceptions\ReconnectRequired;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Str;
use Throwable;

/** Turns a failed Google call into a sentence that says what to do next. */
class GoogleError
{
    public static function message(Throwable $e): string
    {
        if ($e instanceof ReconnectRequired) {
            return $e->getMessage();
        }
        if ($e instanceof LockTimeoutException) {
            return 'Another request is renewing the Google sign-in. Try again in a few seconds.';
        }
        if (! $e instanceof RequestException) {
            return 'Could not reach Google. Check the internet connection of this server and try again.';
        }
        $detail = $e->response->json('error.message');
        $detail = is_string($detail) ? ' Google said: '.Str::limit($detail, 150) : '';

        return match (true) {
            $e->response->status() === 429 => 'Google refused the request: quota exceeded (429). Wait a few minutes. If it happens on the first try, check the quota of this API in Google Cloud; a limit of 0 means access is not granted yet.',
            $e->response->status() === 401 => 'Google rejected the sign-in (401). Reconnect Google in Settings.',
            $e->response->status() === 403 => 'Google denied access (403). Check that the API is enabled in Google Cloud and that this account manages the location.'.$detail,
            $e->response->status() === 404 => 'Google could not find this item (404). It may have been removed, or the location is not verified.',
            $e->response->status() >= 500 => 'Google had a temporary problem ('.$e->response->status().'). Try again later.',
            default => 'Google rejected the request ('.$e->response->status().').'.$detail,
        };
    }
}
