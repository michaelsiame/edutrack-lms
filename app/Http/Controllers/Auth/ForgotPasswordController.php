<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\EmailQueueService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;

class ForgotPasswordController extends Controller
{
    public function show()
    {
        return view('auth.forgot-password');
    }

    public function send(Request $request)
    {
        $request->validate([
            'email' => 'required|string|max:100',
        ]);

        // An email or a phone number; a merged duplicate's old email finds the account that was kept.
        $user = User::candidatesForLogin($request->email)->map->accountToSignIn()->filter()
            ->first(fn ($u) => $u->hasRealEmail()) ?? User::candidatesForLogin($request->email)->first()?->accountToSignIn();

        if (!$user) {
            return back()->with('reset_sent', 'If an account with that email or phone number exists, a password reset link has been sent. Look in Inbox, and also in Spam and Promotions.');
        }

        if (!$user->hasRealEmail()) {
            return back()->withInput()->with('reset_error', 'This account has no email we can send to. Ask the EduTrack office to set a new password for you.');
        }

        $token = Str::random(64);

        // Invalidate any existing reset tokens for this user
        \DB::table('remember_tokens')->where('user_id', $user->id)->delete();

        // Store token in remember_tokens table
        \DB::table('remember_tokens')->insert([
            'user_id' => $user->id,
            'token' => hash('sha256', $token),
            'expires_at' => now()->addMinutes(60),
            'created_at' => now(),
        ]);

        // Queue password reset email
        $resetUrl = route('password.reset', $token);
        $emailService = app(EmailQueueService::class);

        $emailService->sendUrgent(
            $user->email,
            'Password Reset - Edutrack LMS',
            view('emails.password-reset', ['user' => $user, 'resetUrl' => $resetUrl])->render()
        );

        // Saying where it went (masked) is what stops the "I never got it" sign-ups: they look in the right mailbox.
        return back()->with('reset_sent', 'We sent a link to '.$user->maskedEmail().'. Open that email. If it is not in Inbox, look in Spam or Promotions. The link works for 60 minutes.');
    }

    public function resetForm(string $token)
    {
        return view('auth.reset-password', ['token' => $token]);
    }

    public function reset(Request $request)
    {
        $request->validate([
            'token' => 'required',
            'password' => 'required|min:8|confirmed',
        ]);

        $tokenRecord = \DB::table('remember_tokens')
            ->where('token', hash('sha256', $request->token))
            ->where('expires_at', '>', now())
            ->first();

        if (!$tokenRecord) {
            return back()->with('error', 'This link has expired or was already used.');
        }

        $user = User::find($tokenRecord->user_id);

        if (!$user) {
            return back()->with('error', 'This link has expired or was already used.');
        }

        // Opening the link from the email proves the address is theirs, so a
        // student who never verified can sign in straight after the reset.
        $user->update([
            'password_hash' => bcrypt($request->password),
            'email_verified' => true,
        ]);

        // Delete used token
        \DB::table('remember_tokens')->where('id', $tokenRecord->id)->delete();

        return redirect()->route('login')->with('success', 'Your new password is saved. Sign in with your email or phone number and the new password.');
    }
}
