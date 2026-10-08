<?php

namespace Tests\Feature;

use App\Filament\Pages\Auth\Login;
use App\Filament\Pages\Auth\RequestPasswordReset;
use App\Models\User;
use Filament\Auth\Notifications\ResetPassword as ResetPasswordNotification;
use Filament\Auth\Pages\PasswordReset\ResetPassword;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class PasswordResetAndLockoutTest extends TestCase
{
    use RefreshDatabase;

    private const Password = 'correct-horse-42';

    protected function setUp(): void
    {
        parent::setUp();
    }

    // --- Password reset ---

    #[Test]
    public function the_login_page_links_to_the_password_reset(): void
    {
        $this->assertTrue(Filament::getPanel('admin')->hasPasswordReset());
        $this->get('/admin/login')->assertOk()->assertSee('/admin/password-reset/request', false);
    }

    #[Test]
    public function an_account_receives_a_reset_link_by_e_mail(): void
    {
        Notification::fake();
        $user = User::factory()->create();

        Livewire::test(RequestPasswordReset::class)->fillForm(['email' => $user->email])->call('request');

        Notification::assertSentTo($user, ResetPasswordNotification::class);
    }

    #[Test]
    public function an_unknown_e_mail_gets_the_same_answer_and_no_mail(): void
    {
        Notification::fake();

        Livewire::test(RequestPasswordReset::class)->fillForm(['email' => 'nobody@example.com'])->call('request')
            ->assertNotified(__('passwords.sent'));
        Livewire::test(RequestPasswordReset::class)->fillForm(['email' => User::factory()->create()->email])->call('request')
            ->assertNotified(__('passwords.sent'));

        Notification::assertCount(1);
    }

    #[Test]
    public function a_deactivated_account_gets_no_reset_mail(): void
    {
        Notification::fake();
        $user = User::factory()->inactive()->create();

        Livewire::test(RequestPasswordReset::class)->fillForm(['email' => $user->email])->call('request');

        Notification::assertNothingSent();
    }

    #[Test]
    public function the_link_sets_a_new_password_once_and_the_old_one_stops_working(): void
    {
        $user = User::factory()->create(['password' => Hash::make(self::Password)]);
        $token = Password::broker()->createToken($user);

        Livewire::withQueryParams(['email' => $user->email, 'token' => $token])
            ->test(ResetPassword::class, ['email' => $user->email, 'token' => $token])
            ->fillForm(['password' => 'brand-new-secret-77', 'passwordConfirmation' => 'brand-new-secret-77'])
            ->call('resetPassword')
            ->assertHasNoFormErrors();

        $this->assertTrue(Hash::check('brand-new-secret-77', $user->fresh()->password));
        $this->assertFalse(Hash::check(self::Password, $user->fresh()->password));

        Livewire::withQueryParams(['email' => $user->email, 'token' => $token])
            ->test(ResetPassword::class, ['email' => $user->email, 'token' => $token])
            ->fillForm(['password' => 'another-secret-4242', 'passwordConfirmation' => 'another-secret-4242'])
            ->call('resetPassword');

        $this->assertFalse(Hash::check('another-secret-4242', $user->fresh()->password), 'a reset token is single use');
    }

    #[Test]
    public function a_weak_new_password_is_refused_and_the_token_expires(): void
    {
        $user = User::factory()->create(['password' => Hash::make(self::Password)]);
        $token = Password::broker()->createToken($user);

        Livewire::withQueryParams(['email' => $user->email, 'token' => $token])
            ->test(ResetPassword::class, ['email' => $user->email, 'token' => $token])
            ->fillForm(['password' => 'short1', 'passwordConfirmation' => 'short1'])
            ->call('resetPassword')
            ->assertHasFormErrors(['password']);

        $this->assertSame(60, config('auth.passwords.users.expire'));
        $this->travel(61)->minutes();
        $this->assertFalse(Password::broker()->tokenExists($user, $token));
    }

    // --- Lockout ---

    #[Test]
    public function an_account_is_locked_after_repeated_failures_even_with_the_right_password(): void
    {
        $user = User::factory()->create(['password' => Hash::make(self::Password)]);

        for ($i = 0; $i < Login::MaxFailures; $i++) {
            $this->failedAttempt($user->email);
        }

        $this->clearAddressLimit();
        Livewire::test(Login::class)
            ->fillForm(['email' => $user->email, 'password' => self::Password])
            ->call('authenticate')
            ->assertHasFormErrors(['email']);

        $this->assertGuest();
    }

    #[Test]
    public function the_lockout_follows_the_e_mail_not_the_address_and_ignores_the_case(): void
    {
        $user = User::factory()->create(['email' => 'Lock.Me@example.com', 'password' => Hash::make(self::Password)]);

        for ($i = 0; $i < Login::MaxFailures; $i++) {
            $this->failedAttempt('lock.me@EXAMPLE.com');
        }

        $this->assertTrue(RateLimiter::tooManyAttempts(Login::lockoutKey($user->email), Login::MaxFailures));
    }

    #[Test]
    public function another_account_is_not_locked_and_unknown_e_mails_are_counted_like_known_ones(): void
    {
        $other = User::factory()->create(['password' => Hash::make(self::Password)]);

        for ($i = 0; $i < Login::MaxFailures; $i++) {
            $this->failedAttempt('nobody@example.com');
        }

        $this->assertTrue(RateLimiter::tooManyAttempts(Login::lockoutKey('nobody@example.com'), Login::MaxFailures));
        $this->clearAddressLimit();
        Livewire::test(Login::class)->fillForm(['email' => $other->email, 'password' => self::Password])->call('authenticate');
        $this->assertAuthenticatedAs($other);
    }

    #[Test]
    public function the_lockout_ends_after_the_window_and_a_successful_sign_in_resets_the_count(): void
    {
        $user = User::factory()->create(['password' => Hash::make(self::Password)]);

        for ($i = 0; $i < Login::MaxFailures; $i++) {
            $this->failedAttempt($user->email);
        }
        $this->travel(Login::Window + 5)->seconds();

        $this->clearAddressLimit();
        Livewire::test(Login::class)->fillForm(['email' => $user->email, 'password' => self::Password])->call('authenticate');
        $this->assertAuthenticatedAs($user);
        $this->assertSame(0, RateLimiter::attempts(Login::lockoutKey($user->email)));
    }

    #[Test]
    public function a_few_failures_below_the_limit_do_not_lock(): void
    {
        $user = User::factory()->create(['password' => Hash::make(self::Password)]);

        for ($i = 0; $i < Login::MaxFailures - 1; $i++) {
            $this->failedAttempt($user->email);
        }

        $this->clearAddressLimit();
        Livewire::test(Login::class)->fillForm(['email' => $user->email, 'password' => self::Password])->call('authenticate');

        $this->assertAuthenticatedAs($user);
    }

    private function clearAddressLimit(): void
    {
        // Filament's own limit per address (5 a minute) would hide the lockout of the account in these tests.
        RateLimiter::clear('livewire-rate-limiter:'.sha1(Login::class.'|authenticate|'.request()->ip()));
    }

    private function failedAttempt(string $email): void
    {
        $this->clearAddressLimit();

        try {
            Livewire::test(Login::class)->fillForm(['email' => $email, 'password' => 'wrong-password-0'])->call('authenticate');
        } catch (ValidationException) {
        }
    }
}
