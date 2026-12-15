<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\Role;
use App\Models\UserRole;
use Illuminate\Support\Facades\Auth;
use Laravel\Socialite\Facades\Socialite;

class GoogleController extends Controller
{
    public function redirect()
    {
        return Socialite::driver('google')->redirect();
    }

    public function callback()
    {
        // The person pressed Cancel on Google's page.
        if (request('error') === 'access_denied') {
            return redirect()->route('login')->with('google_error',
                'Google sign-in was cancelled. Press Sign in with Google again, or use your email and password.');
        }

        try {
            $googleUser = Socialite::driver('google')->user();
        } catch (\Laravel\Socialite\Two\InvalidStateException $e) {
            // The sign-in started in one browser and came back in another. This is what happens when the site is
            // opened inside WhatsApp or Facebook: Google finishes in Chrome, which never saw the start. It used to
            // send people back to the login page with only a passing toast, so it looked like the page just reloaded.
            \Illuminate\Support\Facades\Log::warning('Google sign-in came back to a different browser', [
                'agent' => substr((string) request()->userAgent(), 0, 200),
            ]);

            return redirect()->route('login')->with('google_error',
                'Google sign-in did not finish. This happens when edutrackzambia.com is opened inside WhatsApp or Facebook. '
                .'Open edutrackzambia.com in Chrome (or your phone\'s browser) and press Sign in with Google there, '
                .'or sign in with your email and password.');
        } catch (\Exception $e) {
            \Illuminate\Support\Facades\Log::error('Google OAuth callback failed', [
                'error' => $e->getMessage(),
                'request' => request()->only(['error', 'error_description', 'state']),
            ]);

            return redirect()->route('login')->with('google_error',
                'Google sign-in did not work this time. Please try again, or sign in with your email and password.');
        }

        // A merged duplicate still answers for its Google account and email, so Google sign-in lands on the
        // account that was kept instead of making a new one.
        $user = User::withTrashed()
            ->where(fn ($q) => $q->whereNull('deleted_at')->orWhereNotNull('merged_into_id'))
            ->where(fn ($q) => $q->where('google_id', $googleUser->id)->orWhere('email', $googleUser->email))
            ->orderByRaw('deleted_at IS NOT NULL')
            ->first()?->accountToSignIn();

        if ($user) {
            // Update google_id if not set
            if (!$user->google_id) {
                $user->update(['google_id' => $googleUser->id]);
            }
        } else {
            // Create new user
            $user = User::create([
                'first_name' => $googleUser->user['given_name'] ?? explode(' ', $googleUser->name)[0],
                'last_name' => $googleUser->user['family_name'] ?? (explode(' ', $googleUser->name)[1] ?? ''),
                'username' => $googleUser->email,
                'email' => $googleUser->email,
                'google_id' => $googleUser->id,
                'avatar_url' => $googleUser->avatar,
                'password_hash' => bcrypt(uniqid()),
                'status' => 'active',
                'email_verified' => true,
            ]);

            // Assign student role
            UserRole::create([
                'user_id' => $user->id,
                'role_id' => Role::STUDENT, // Student
            ]);
        }

        if ($user->status !== 'active') {
            return redirect()->route('login')
                ->with('google_error', 'Your account has been suspended. Please contact support.');
        }

        Auth::login($user);

        return redirect()->route('dashboard');
    }
}
