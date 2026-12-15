<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class LoginController extends Controller
{
    public function show()
    {
        return view('auth.login');
    }

    public function login(Request $request)
    {
        // "email" is the field's name for old bookmarks and tests; it takes an email, a phone number or a username.
        $request->validate([
            'email' => 'required|string|max:100',
            'password' => 'required',
        ]);

        // Every account the name could mean (several people share a family phone; a merged duplicate still
        // answers to its old email and password), and the first whose password matches.
        $user = null;
        foreach (User::candidatesForLogin($request->email) as $candidate) {
            if (Hash::check($request->password, $candidate->password_hash)) {
                $user = $candidate->accountToSignIn();
                break;
            }
        }

        if ($user) {
            if ($user->status !== 'active') {
                throw ValidationException::withMessages([
                    'email' => ['Your account has been suspended. Please contact support.'],
                ]);
            }

            // No "verify your email first" here any more (16 Dec 2026): the link often went to Spam, the student
            // could not get in, and signed up again with another address.
            Auth::login($user, $request->boolean('remember'));
            $request->session()->regenerate();

            return redirect()->intended(route('dashboard'));
        }

        // Accounts made with "Sign in with Google" have a random password nobody knows, so a plain "do not match"
        // sent those students round in circles. The hint goes on every failure (it does not reveal which emails
        // have accounts).
        throw ValidationException::withMessages([
            'email' => ['That email or phone number and password do not match. If you joined with Google, press Sign in with Google below, or use "Forgot password?" to set a password.'],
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
