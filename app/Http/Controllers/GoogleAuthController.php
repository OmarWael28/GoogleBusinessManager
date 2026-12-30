<?php
namespace App\Http\Controllers;

use App\Models\User;
use App\Services\GoogleOAuth;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Throwable;

class GoogleAuthController
{
    public function __construct(private GoogleOAuth $google) {}

    public function redirect(Request $request, bool $business = false)
    {
        $request->session()->put('oauth', ['state' => $state = Str::random(40), 'business' => $business]);

        return redirect()->away($this->google->url($state, $business, $request->user()?->email));
    }

    public function connect(Request $request)
    {
        return $this->redirect($request, true);
    }

    public function callback(Request $request)
    {
        $oauth = $request->session()->pull('oauth');
        $state = $request->query('state');
        abort_unless($oauth && is_string($state) && hash_equals($oauth['state'], $state), 403, 'Invalid OAuth state.');

        $home = $request->user() ? 'dashboard' : 'login';
        $code = $request->query('code');
        if (! is_string($code)) {
            return redirect()->route($home)->with('error', 'Google authorization was cancelled.');
        }

        try {
            $token = $this->google->exchange($code);
            $id = $this->google->identity($token['access_token']);
        } catch (Throwable $e) {
            // The connection error text holds the cURL reason and URL, never the code or client secret.
            logger()->warning('Google OAuth failed', ['type' => $e::class]
                + ($e instanceof ConnectionException ? ['reason' => $e->getMessage()] : []));

            return redirect()->route($home)->with('error', $e instanceof ConnectionException
                ? 'This server could not reach Google. Check its internet connection and PHP SSL certificates (see README), then try again.'
                : 'Google sign-in failed. Check the client ID, secret and redirect URI, then try again.');
        }
        abort_if(empty($id['sub']) || empty($id['email']), 403);

        if ($request->user() && $request->user()->google_sub !== $id['sub']) {
            return redirect()->route('dashboard')->with('error', 'Choose the same Google account you signed in with.');
        }

        $user = User::updateOrCreate(['google_sub' => $id['sub']], [
            'email' => $id['email'],
            'name' => $id['name'] ?? $id['email'],
            'avatar' => $id['picture'] ?? null,
        ]);
        Auth::login($user);
        $request->session()->regenerate();

        $granted = in_array(GoogleOAuth::BUSINESS, explode(' ', $token['scope'] ?? ''), true);
        $refresh = $token['refresh_token'] ?? null;

        // Without a refresh token (new or stored) publishing would stop within an hour.
        if ($granted && ($refresh || $user->connection()->whereNotNull('refresh_token')->exists())) {
            $data = ['access_token' => $token['access_token'], 'expires_at' => now()->addSeconds($token['expires_in'])];
            $user->connection()->updateOrCreate([], $data + ($refresh ? ['refresh_token' => $refresh] : []));
        } elseif (! $oauth['business'] && ! $user->connection()->exists()) {
            return $this->redirect($request, true);
        } elseif ($oauth['business']) {
            return redirect()->route('dashboard')->with('error', $granted
                ? 'Google did not allow offline access. Remove this app in your Google Account permissions, then connect again.'
                : 'Business Profile permission was not granted. Connect again and tick the Business Profile checkbox.');
        }

        return redirect()->route('dashboard');
    }

    public function disconnect(Request $request)
    {
        $connection = $request->user()->connection;
        $revoked = true;
        if ($connection) {
            try {
                $revoked = $this->google->revoke($connection->refresh_token ?? $connection->access_token);
            } catch (Throwable) {
                $revoked = false;
            }
            $connection->delete();
        }

        return redirect()->route('dashboard')->with($revoked ? 'status' : 'error', $revoked ? 'Google disconnected.'
            : 'Stored credentials removed, but Google did not confirm revocation. Check your Google Account permissions.');
    }

    public function logout(Request $request)
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
