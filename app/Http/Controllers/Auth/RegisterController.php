<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\Role;
use App\Models\UserRole;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules;
use Illuminate\Support\Str;
use App\Support\Phone;

class RegisterController extends Controller
{
    public function show()
    {
        return view('auth.register');
    }

    public function register(Request $request)
    {
        $request->validate([
            'first_name' => 'required|string|max:50',
            'last_name' => 'required|string|max:50',
            // rfc,filter: refuses addresses with no proper domain, such as "name@surname" (one got in on 14 Dec 2026)
            'email' => 'required|string|email:rfc,filter|max:100',
            'phone' => ['required', 'string', 'max:20', function ($attr, $value, $fail) {
                if (!Phone::key($value)) {
                    $fail('Enter your phone number, for example 0977 123 456.');
                }
            }],
            'password' => ['required', 'confirmed', Rules\Password::defaults()->min(8)->mixedCase()->numbers()],
        ], [
            'email.email' => 'Enter your full email address, for example name@gmail.com.',
            'phone.required' => 'Enter your phone number. You can sign in with it if you forget your email.',
        ]);

        // People who could not get in used to sign up again with another email (16 Dec 2026: 7 students had 2 or
        // 3 accounts). An email or phone that already has an account stops here and says how to get in.
        $existing = User::candidatesForLogin($request->email)->first();
        if ($existing) {
            return back()->withInput($request->except('password', 'password_confirmation'))->withErrors([
                'email' => 'You already have an account with this email. Press "Sign in" and use it, or "Forgot password?" if you do not remember the password.',
            ]);
        }
        $samePhone = User::where('phone_key', Phone::key($request->phone))->first()
            ?? User::onlyTrashed()->whereNotNull('merged_into_id')->where('phone_key', Phone::key($request->phone))->first()?->accountToSignIn();
        if ($samePhone) {
            return back()->withInput($request->except('password', 'password_confirmation'))->withErrors([
                'phone' => 'This phone number already has an account (email '.$samePhone->maskedEmail().'). Press "Sign in" and type this phone number with your password, or press "Forgot password?".',
            ]);
        }

        // Softer checks: a likely typo in the email, or someone with the same name. Asked once; the person can
        // tick "this is right" and carry on (two people can share a name).
        if (!$request->boolean('confirmed_details')) {
            $warnings = [];
            if ($suggestion = self::emailSuggestion($request->email)) {
                $warnings[] = 'Check your email: did you mean '.$suggestion.'? If the email is wrong, your login link and receipts never reach you.';
            }
            $sameName = User::whereRaw('LOWER(TRIM(first_name)) = ? AND LOWER(TRIM(last_name)) = ?', [
                mb_strtolower(trim($request->first_name)), mb_strtolower(trim($request->last_name)),
            ])->first();
            if ($sameName) {
                $warnings[] = 'Someone called '.$sameName->full_name.' already has an account (email '.$sameName->maskedEmail().'). If that is you, do not make a new one: press "Sign in", or "Forgot password?".';
            }
            if ($warnings) {
                return back()->withInput($request->except('password', 'password_confirmation'))->with('signup_warnings', $warnings);
            }
        }

        $user = User::create([
            'first_name' => trim($request->first_name),
            'last_name' => trim($request->last_name),
            'username' => self::uniqueUsername($request->email),
            'email' => trim($request->email),
            'phone' => trim($request->phone),
            'password_hash' => Hash::make($request->password),
            'status' => 'active',
            'email_verified' => false,
        ]);

        UserRole::create([
            'user_id' => $user->id,
            'role_id' => Role::STUDENT,
        ]);

        event(new Registered($user));

        $emailService = app(\App\Services\EmailQueueService::class);
        $emailService->sendTemplated($user->email, 'Welcome', [
            'first_name' => $user->first_name ?? $user->full_name,
            'email' => $user->email,
            'login_url' => route('login'),
        ]);
        $emailService->sendNotification($user->id, 'Welcome to Edutrack!', 'Your account has been created successfully.', 'welcome');

        // Straight in: no "check your email first" (the email often landed in Spam and the student was stuck).
        Auth::login($user);
        $request->session()->regenerate();

        return redirect()->route('dashboard')->with('success',
            'Your account is ready. Next time, sign in with your phone number '.Phone::display($user->phone_key).' or your email, and your password.');
    }

    /** gmail.com for "gmial.com", "gmail.co", "78gmail.com", "email.com"; null when the domain looks right. */
    public static function emailSuggestion(string $email): ?string
    {
        [$local, $domain] = array_pad(explode('@', strtolower(trim($email)), 2), 2, '');
        $known = ['gmail.com', 'yahoo.com', 'outlook.com', 'hotmail.com', 'icloud.com'];
        if ($domain === '' || in_array($domain, $known, true)) {
            return null;
        }
        if (str_contains($domain, 'gmail') || str_contains($domain, 'gmai')) {
            return $local.'@gmail.com';
        }
        foreach ($known as $good) {
            if (levenshtein($domain, $good) <= 2) {
                return $local.'@'.$good;
            }
        }

        return null;
    }

    /** Nobody types a username any more; it is made from the email and kept unique. */
    public static function uniqueUsername(string $email): string
    {
        $base = substr(preg_replace('/[^a-z0-9._]/', '', strtolower(strstr($email, '@', true) ?: 'student')) ?: 'student', 0, 40);
        $name = $base;
        while (User::withTrashed()->where('username', $name)->exists()) {
            $name = $base.random_int(100, 9999);
        }

        return $name;
    }
}
