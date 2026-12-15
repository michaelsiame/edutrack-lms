<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * A student who signs up with email and password must be able to log in. The token used to be dropped by mass
 * assignment, so the link never matched and login refused the account forever; then (16 Dec 2026) the link kept
 * landing in Spam, so sign-in no longer waits for it at all. Old links already sent still work.
 */
class EmailVerificationTest extends TestCase
{
    use DatabaseTransactions;

    private function register(): User
    {
        $this->withoutMiddleware(\App\Http\Middleware\VerifyCsrfToken::class);
        // The test schema starts with no roles; registration gives every new user the Student role
        \Illuminate\Support\Facades\DB::table('roles')->insertOrIgnore(['id' => \App\Models\Role::STUDENT, 'role_name' => 'Student']);
        $this->post('/register', [
            'first_name' => 'Test', 'last_name' => 'Student'.uniqid(),
            'email' => 'verify-'.uniqid().'@example.com', 'phone' => '09'.random_int(60000000, 69999999),
            'password' => 'Learn2026x', 'password_confirmation' => 'Learn2026x',
        ])->assertRedirect(route('dashboard'));

        return User::latest('id')->firstOrFail();
    }

    public function test_a_new_student_is_signed_in_straight_away_and_can_sign_in_again_unverified(): void
    {
        $user = $this->register();

        $this->assertAuthenticatedAs($user);
        $this->assertFalse($user->email_verified);

        $this->post('/logout');
        $this->post('/login', ['email' => $user->email, 'password' => 'Learn2026x'])->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($user);
    }

    public function test_a_link_already_sent_still_verifies_the_account(): void
    {
        $user = $this->register();
        $user->forceFill(['email_verification_token' => $token = str_repeat('a', 64), 'email_verification_expires' => now()->addDay()])->save();
        $this->post('/logout');

        $this->get('/verify-email/'.$token)->assertRedirect(route('login'));
        $this->assertTrue($user->fresh()->email_verified);
    }
}
