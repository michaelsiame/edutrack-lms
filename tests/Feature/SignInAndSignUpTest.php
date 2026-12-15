<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * 16 Dec 2026: most students are not at home with computers. Verification emails went to Spam, people forgot which
 * email they used or typed it wrong, and signed up again: 7 people had 2 or 3 accounts. Now they can sign in with
 * their phone number, sign-up stops a second account and asks about a likely typo, and a merged duplicate's old
 * email and password still get the person in.
 */
class SignInAndSignUpTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(\App\Http\Middleware\VerifyCsrfToken::class);
        DB::table('roles')->insertOrIgnore(['id' => \App\Models\Role::STUDENT, 'role_name' => 'Student']);
    }

    private function phone(): string
    {
        return '09'.random_int(60000000, 69999999);
    }

    private function person(array $extra = []): User
    {
        return User::create($extra + [
            'username' => 'p'.uniqid(), 'email' => 'p-'.uniqid().'@example.com', 'first_name' => 'Mutale',
            'last_name' => 'Banda'.uniqid(), 'phone' => $this->phone(), 'password_hash' => bcrypt('Learn2026x'),
            'status' => 'active', 'email_verified' => false,
        ]);
    }

    private function signUp(array $fields)
    {
        return $this->from('/register')->post('/register', $fields + [
            'first_name' => 'Chanda', 'last_name' => 'Mwale'.uniqid(), 'email' => 'c-'.uniqid().'@example.com',
            'phone' => $this->phone(), 'password' => 'Learn2026x', 'password_confirmation' => 'Learn2026x',
        ]);
    }

    public function test_a_student_signs_in_with_their_phone_number_written_any_way(): void
    {
        $user = $this->person(['phone' => '0977 123 456']);
        $this->assertSame('977123456', $user->phone_key);

        foreach (['0977123456', '+260 977 123 456', '260977123456', '977-123-456'] as $typed) {
            $this->post('/login', ['email' => $typed, 'password' => 'Learn2026x'])->assertRedirect(route('dashboard'));
            $this->assertAuthenticatedAs($user);
            $this->post('/logout');
        }
    }

    public function test_two_accounts_on_one_family_phone_each_sign_in_with_their_own_password(): void
    {
        $mother = $this->person(['phone' => '0966 555 444']);
        $son = $this->person(['phone' => '0966555444', 'password_hash' => bcrypt('Other2026x')]);

        $this->post('/login', ['email' => '0966555444', 'password' => 'Other2026x'])->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($son);
        $this->assertNotSame($mother->id, auth()->id());
    }

    public function test_sign_up_needs_no_username_and_signs_the_student_in(): void
    {
        $this->signUp(['email' => $email = 'new-'.uniqid().'@example.com', 'phone' => '0955 000 111'])
            ->assertRedirect(route('dashboard'));

        $user = User::where('email', $email)->firstOrFail();
        $this->assertAuthenticatedAs($user);
        $this->assertNotEmpty($user->username);
        $this->assertSame('955000111', $user->phone_key);
    }

    public function test_a_phone_that_already_has_an_account_is_sent_to_sign_in(): void
    {
        $this->person(['phone' => '0977 222 333', 'email' => 'shine-'.uniqid().'@gmail.com']);

        $this->signUp(['phone' => '+260977222333'])
            ->assertRedirect('/register')
            ->assertSessionHasErrors('phone');
        $this->assertStringContainsString('already has an account (email sh***@gmail.com)', session('errors')->first('phone'));
        $this->assertGuest();
    }

    public function test_an_email_that_already_has_an_account_is_sent_to_sign_in(): void
    {
        $existing = $this->person();

        $this->signUp(['email' => $existing->email])->assertSessionHasErrors('email');
        $this->assertSame(1, User::where('email', $existing->email)->count());
    }

    public function test_a_likely_email_typo_is_asked_about_once_then_allowed(): void
    {
        $email = 'mutale'.uniqid().'@gmial.com';

        $this->signUp(['email' => $email, 'last_name' => 'Zulu'.uniqid()])
            ->assertRedirect('/register')
            ->assertSessionHas('signup_warnings', fn ($w) => str_contains($w[0], '@gmail.com'));
        $this->assertDatabaseMissing('users', ['email' => $email]);

        $this->signUp(['email' => $email, 'confirmed_details' => '1'])->assertRedirect(route('dashboard'));
        $this->assertDatabaseHas('users', ['email' => $email]);
    }

    public function test_the_same_name_is_asked_about_before_a_second_account(): void
    {
        $existing = $this->person();

        $this->signUp(['first_name' => ' mutale ', 'last_name' => strtoupper($existing->last_name)])
            ->assertSessionHas('signup_warnings', fn ($w) => str_contains(implode(' ', $w), 'already has an account'));
        $this->assertGuest();
    }

    public function test_the_old_email_and_password_of_a_merged_account_open_the_kept_one(): void
    {
        $kept = $this->person();
        $spare = $this->person(['password_hash' => bcrypt('Spare2026x')]);
        $spare->forceFill(['merged_into_id' => $kept->id])->save();
        $spare->delete();

        $this->post('/login', ['email' => $spare->email, 'password' => 'Spare2026x'])->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($kept);
    }

    public function test_forgot_password_takes_a_phone_number_and_says_where_the_link_went(): void
    {
        $this->person(['phone' => '0977 888 999', 'email' => 'tulumbe-'.uniqid().'@gmail.com']);

        $this->from('/forgot-password')->post('/forgot-password', ['email' => '0977888999'])
            ->assertSessionHas('reset_sent', fn ($m) => str_contains($m, 'tu***@gmail.com') && str_contains($m, 'Spam'));
    }

    public function test_the_reset_link_alone_is_enough_to_set_a_new_password(): void
    {
        $user = $this->person();
        DB::table('remember_tokens')->insert(['user_id' => $user->id, 'token' => hash('sha256', $t = str_repeat('b', 64)),
            'expires_at' => now()->addHour(), 'created_at' => now()]);

        $this->post(route('password.update'), ['token' => $t, 'password' => 'Fresh2026x', 'password_confirmation' => 'Fresh2026x'])
            ->assertRedirect(route('login'));
        $this->post('/login', ['email' => $user->email, 'password' => 'Fresh2026x'])->assertRedirect(route('dashboard'));
    }
}
