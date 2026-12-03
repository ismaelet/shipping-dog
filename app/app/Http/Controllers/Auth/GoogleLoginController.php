<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use GuzzleHttp\Exception\RequestException;
use GuzzleHttp\Exception\ResponseException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Laravel\Socialite\Contracts\User as ContractsUser;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\InvalidStateException;
use Throwable;

class GoogleLoginController extends Controller
{
    /**
     * Redirect the user to the Google authentication page.
     */
    public function redirect(Request $request): RedirectResponse
    {
        if ($request->filled('intended')) {
            $request->session()->put(
                'url.intended',
                $request->string('intended')->toString()
            );
        }

        $response = Socialite::driver('google')->redirect();
        $request->session()->put('google_oauth_started_at', time());

        return $response;
    }

    /**
     * Obtain the user information from Google.
     */
    public function callback(Request $request): RedirectResponse
    {
        $context = $this->oauthContext($request);

        // Google returns an error when the user denies or cancels login.
        if ($request->filled('error')) {
            Log::channel('single')->info('Google OAuth login was cancelled or rejected.', $context);

            return redirect()
                ->route('login')
                ->withErrors([
                    'google' => 'Google login was cancelled. Please try again.',
                ]);
        }

        // Do not call Socialite without an authorization code.
        if (! $request->filled('code')) {
            return redirect()
                ->route('login')
                ->withErrors([
                    'google' => 'The Google login request was incomplete. Please try again.',
                ]);
        }

        try {
            $googleUser = Socialite::driver('google')->user();
        } catch (InvalidStateException $e) {
            Log::channel('single')->info('Invalid Google OAuth state.', $context);

            return redirect()
                ->route('login')
                ->withErrors([
                    'google' => 'The Google login session expired. Please try again.',
                ]);
        } catch (RequestException $e) {
            $response = $e instanceof ResponseException ? $e->getResponse() : null;
            $payload = $response ? json_decode((string) $response->getBody(), true) : null;
            $error = is_array($payload) ? ($payload['error'] ?? null) : null;
            // Only record known error identifiers, never provider bodies or exception messages.
            $error = in_array($error, [
                'invalid_grant', 'invalid_client', 'unauthorized_client',
                'invalid_request', 'unsupported_grant_type', 'invalid_scope',
            ], true) ? $error : 'unknown';
            $context += ['status' => $response?->getStatusCode(), 'provider_error' => $error];

            if ($response?->getStatusCode() === 400 && $error === 'invalid_grant') {
                Log::channel('single')->info('Google OAuth code expired or was rejected.', $context);
            } else {
                Log::error('Google OAuth token request failed.', $context);
            }

            return redirect()
                ->route('login')
                ->withErrors([
                    'google' => 'Google login could not be completed. Please try again.',
                ]);
        } catch (Throwable $e) {
            Log::error('Google OAuth unexpected failure.', $context + [
                'exception_class' => $e::class,
                'exception_file' => $e->getFile(),
                'exception_line' => $e->getLine(),
            ]);

            return redirect()
                ->route('login')
                ->withErrors([
                    'google' => 'Google login could not be completed. Please try again.',
                ]);
        }

        $request->session()->forget('google_oauth_started_at');

        $intendedUrl = $request->session()->pull(
            'url.intended',
            route('user-dashboard')
        );

        $email = $googleUser->getEmail();

        $user = User::query()
            ->where('google_id', $googleUser->getId())
            ->orWhere('email', $email)
            ->first();

        if (! $user) {
            $user = $this->registerUser($googleUser);
        }

        if (! $user->google_id) {
            $this->linkGoogleAccount($user, $googleUser);
        }

        Auth::login($user, remember: true);

        LoginController::mergeGuestCart();

        $request->session()->regenerate();

        return redirect()->intended($intendedUrl);
    }

    /** Diagnostics deliberately exclude codes, state values, cookies and session IDs. */
    private function oauthContext(Request $request): array
    {
        $state = $request->session()->get('state');
        $incomingState = $request->input('state');
        $startedAt = $request->session()->get('google_oauth_started_at');

        return [
            'has_code' => $request->filled('code'),
            'has_state' => $request->filled('state'),
            'has_session_state' => is_string($state) && $state !== '',
            'state_matches' => is_string($state) && is_string($incomingState)
                && $state !== '' && hash_equals($state, $incomingState),
            'has_session_cookie' => $request->hasCookie(config('session.cookie')),
            'login_age_seconds' => is_numeric($startedAt) ? max(0, time() - (int) $startedAt) : null,
            'session_driver' => config('session.driver'),
            'session_lifetime_minutes' => config('session.lifetime'),
            'session_domain' => config('session.domain'),
            'session_secure' => config('session.secure'),
            'session_same_site' => config('session.same_site'),
            'host' => $request->getHost(),
            'is_secure' => $request->isSecure(),
        ];
    }

    private function registerUser(ContractsUser $googleUser): User
    {
        $user = new User;
        $user->google_id = $googleUser->getId();
        $user->name = $googleUser->getName()
            ?: $googleUser->getNickname()
            ?: $googleUser->getEmail();
        $user->email = $googleUser->getEmail();
        $user->avatar = $googleUser->getAvatar();
        $user->password = Hash::make(str()->random(64));
        $user->save();

        return $user;
    }

    private function linkGoogleAccount(
        User $user,
        ContractsUser $googleUser
    ): User {
        $user->google_id = $googleUser->getId();
        $user->avatar = $googleUser->getAvatar();
        $user->save();

        return $user;
    }
}
