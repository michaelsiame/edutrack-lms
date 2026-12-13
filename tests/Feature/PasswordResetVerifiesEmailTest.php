<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * 13 Dec 2026: students added by the office had never verified their email,
 * so sign-in sent them to "verify your email". Resetting the password through
 * the emailed link proves the address, so it now counts as verified.
 */
class PasswordResetVerifiesEmailTest extends TestCase
{
    use DatabaseTransactions;

    public function test_a_password_reset_marks_the_email_verified_and_the_student_can_sign_in(): void
    {
        $user = User::create(['username' => 'reset'.uniqid(), 'email' => 'reset-'.uniqid().'@example.com', 'first_name' => 'Reset',
            'last_name' => 'Test', 'password_hash' => bcrypt('old-password'), 'status' => 'active', 'email_verified' => false]);
        $token = Str::random(64);
        DB::table('remember_tokens')->insert(['user_id' => $user->id, 'token' => hash('sha256', $token),
            'expires_at' => now()->addHour(), 'created_at' => now()]);

        $this->post(route('password.update'), ['token' => $token, 'email' => $user->email,
            'password' => 'New-pass-2026', 'password_confirmation' => 'New-pass-2026'])->assertRedirect(route('login'));

        $this->assertTrue($user->fresh()->email_verified);
        $this->post(route('login'), ['email' => $user->email, 'password' => 'New-pass-2026'])->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($user->fresh());
    }
}
