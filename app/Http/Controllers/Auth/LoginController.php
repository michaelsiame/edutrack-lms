<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

class LoginController extends Controller
{
    public function show()
    {
        return view('auth.login');
    }

    public function login(Request $request)
    {
        $request->validate([
            'email' => 'required|email',
            'password' => 'required',
        ]);

        $credentials = [
            'email' => $request->email,
            'password' => $request->password,
        ];

        if (Auth::attempt($credentials, $request->boolean('remember'))) {
            $request->session()->regenerate();

            $user = Auth::user();

            if ($user->status !== 'active') {
                Auth::logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();

                throw ValidationException::withMessages([
                    'email' => ['Your account has been suspended. Please contact support.'],
                ]);
            }

            // Check if email is verified
            if (!$user->email_verified && !$user->google_id) {
                Auth::logout();

                return redirect()->route('verification.notice')
                    ->with('email', $user->email)
                    ->with('warning', 'Please verify your email address before logging in.');
            }

            return redirect()->intended(route('dashboard'));
        }

        // Accounts made with "Sign in with Google" have a random password nobody knows, so a plain "do not match"
        // sent those students round in circles. The hint goes on every failure (it does not reveal which emails
        // have accounts).
        throw ValidationException::withMessages([
            'email' => ['That email and password do not match. If you joined with Google, press Sign in with Google below, or use "Forgot password?" to set a password.'],
        ]);
    }

    public function logout(Request $request)
    {
        Auth::logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('home');
    }
}
