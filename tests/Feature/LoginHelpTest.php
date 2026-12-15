<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\InvalidStateException;
use Tests\TestCase;

/**
 * 15 Dec 2026: a student could not get in. Google sign-in started inside WhatsApp and came back in Chrome, so it
 * failed and the login page only flashed a toast (it "just reloaded"); her Google-made account had no password she
 * knew; and a family member had signed up as "Kenneth@siamapande", an address no email can reach.
 */
class LoginHelpTest extends TestCase
{
    use DatabaseTransactions;

    public function test_sign_up_refuses_an_email_with_no_proper_domain(): void
    {
        $this->withoutMiddleware(\App\Http\Middleware\VerifyCsrfToken::class);

        $this->from('/register')->post('/register', [
            'first_name' => 'Test', 'last_name' => 'Student', 'username' => 'nodomain'.uniqid(),
            'email' => 'Kenneth@siamapande', 'phone' => '0970000000',
            'password' => 'Learn2026x', 'password_confirmation' => 'Learn2026x',
        ])->assertRedirect('/register')->assertSessionHasErrors('email');

        $this->assertDatabaseMissing('users', ['email' => 'Kenneth@siamapande']);
    }

    public function test_google_coming_back_to_another_browser_explains_what_to_do(): void
    {
        $driver = \Mockery::mock();
        $driver->shouldReceive('user')->andThrow(new InvalidStateException());
        Socialite::shouldReceive('driver')->with('google')->andReturn($driver);

        $this->get('/auth/google/callback?state=x&code=y')
            ->assertRedirect(route('login'))
            ->assertSessionHas('google_error');

        $this->followingRedirects()->get('/auth/google/callback?state=x&code=y')
            ->assertSee('opened inside WhatsApp or Facebook', false);
    }

    public function test_cancelling_on_google_says_so(): void
    {
        $this->get('/auth/google/callback?error=access_denied&state=x')
            ->assertRedirect(route('login'))
            ->assertSessionHas('google_error', fn ($m) => str_contains($m, 'cancelled'));
    }

    public function test_a_wrong_password_points_google_users_to_the_way_in(): void
    {
        $this->withoutMiddleware(\App\Http\Middleware\VerifyCsrfToken::class);

        $this->from('/login')->post('/login', ['email' => 'nobody-'.uniqid().'@example.com', 'password' => 'wrong'])
            ->assertSessionHasErrors(['email' => 'That email or phone number and password do not match. If you joined with Google, press Sign in with Google below, or use "Forgot password?" to set a password.']);
    }

    public function test_the_login_page_warns_when_opened_inside_whatsapp(): void
    {
        $whatsapp = 'Mozilla/5.0 (Linux; Android 12; SM-A125F Build/SP1A; wv) AppleWebKit/537.36 (KHTML, like Gecko) Version/4.0 Chrome/120.0 Mobile Safari/537.36 WhatsApp/2.24';
        $this->withHeader('User-Agent', $whatsapp)->get('/login')->assertSee('You opened this page inside an app');

        $chrome = 'Mozilla/5.0 (Linux; Android 12; SM-A125F) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0 Mobile Safari/537.36';
        $this->withHeader('User-Agent', $chrome)->get('/login')->assertDontSee('You opened this page inside an app');
    }
}
