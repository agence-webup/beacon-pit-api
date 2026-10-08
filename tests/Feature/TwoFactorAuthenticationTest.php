<?php

namespace Tests\Feature;

use App\Filament\Resources\Users\Pages\ListUsers;
use App\Models\User;
use Filament\Auth\MultiFactor\App\AppAuthentication;
use Filament\Auth\Pages\Login;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class TwoFactorAuthenticationTest extends TestCase
{
    use RefreshDatabase;

    private const Password = 'correct-horse-42';

    #[Test]
    public function the_authenticator_app_is_offered_on_the_admin_panel(): void
    {
        $this->assertArrayHasKey('app', Filament::getPanel('admin')->getMultiFactorAuthenticationProviders());
    }

    #[Test]
    public function it_is_optional_by_default_outside_production(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get('/admin')->assertOk();
    }

    #[Test]
    public function signing_in_with_it_enabled_asks_for_a_code_and_refuses_a_wrong_one(): void
    {
        $user = $this->userWithTwoFactor();

        $login = Livewire::test(Login::class)
            ->fillForm(['email' => $user->email, 'password' => self::Password])
            ->call('authenticate');

        $this->assertGuest();

        $login->set('data.multiFactor.app.code', '000000')->call('authenticate');

        $this->assertGuest();
    }

    #[Test]
    public function a_valid_code_completes_the_sign_in(): void
    {
        $user = $this->userWithTwoFactor();
        $code = AppAuthentication::make()->getCurrentCode($user);

        Livewire::test(Login::class)
            ->fillForm(['email' => $user->email, 'password' => self::Password])
            ->call('authenticate')
            ->set('data.multiFactor.app.code', $code)
            ->call('authenticate');

        $this->assertAuthenticatedAs($user);
    }

    #[Test]
    public function a_recovery_code_signs_in_once(): void
    {
        $user = $this->userWithTwoFactor(['abcd-1234-efgh', 'zzzz-9999-yyyy']);

        Livewire::test(Login::class)
            ->fillForm(['email' => $user->email, 'password' => self::Password])
            ->call('authenticate')
            ->set('data.multiFactor.app.useRecoveryCode', true)
            ->set('data.multiFactor.app.recoveryCode', 'abcd-1234-efgh')
            ->call('authenticate');

        $this->assertAuthenticatedAs($user);
        auth()->logout();

        $remaining = $user->fresh()->getAppAuthenticationRecoveryCodes();
        $this->assertCount(1, $remaining);

        Livewire::test(Login::class)
            ->fillForm(['email' => $user->email, 'password' => self::Password])
            ->call('authenticate')
            ->set('data.multiFactor.app.useRecoveryCode', true)
            ->set('data.multiFactor.app.recoveryCode', 'abcd-1234-efgh')
            ->call('authenticate');

        $this->assertGuest();
    }

    #[Test]
    public function the_secret_and_the_recovery_codes_are_stored_encrypted_and_never_exposed(): void
    {
        $user = $this->userWithTwoFactor();
        $raw = DB::table('users')->where('id', $user->id)->first();

        $this->assertNotSame('JBSWY3DPEHPK3PXP', $raw->app_authentication_secret);
        $this->assertStringNotContainsString('JBSWY3DPEHPK3PXP', (string) $raw->app_authentication_secret);
        $this->assertNotNull($raw->app_authentication_recovery_codes);
        $this->assertArrayNotHasKey('app_authentication_secret', $user->fresh()->toArray());
        $this->assertArrayNotHasKey('app_authentication_recovery_codes', $user->fresh()->toArray());
    }

    #[Test]
    public function an_administrator_can_reset_another_accounts_two_factor(): void
    {
        $admin = User::factory()->admin()->create();
        $lost = $this->userWithTwoFactor();

        $this->actingAs($admin);
        Livewire::test(ListUsers::class)->callTableAction('resetTwoFactor', $lost);

        $this->assertFalse($lost->fresh()->hasTwoFactorEnabled());
        $this->assertNull($lost->fresh()->getAppAuthenticationRecoveryCodes());
    }

    #[Test]
    public function the_reset_is_not_offered_on_ones_own_account_nor_for_an_account_without_it(): void
    {
        $admin = $this->userWithTwoFactor(admin: true);
        $without = User::factory()->create();

        $this->actingAs($admin);
        Livewire::test(ListUsers::class)
            ->assertTableActionHidden('resetTwoFactor', $admin)
            ->assertTableActionHidden('resetTwoFactor', $without);
    }

    #[Test]
    public function a_non_administrator_cannot_open_the_users_list_to_reset_anything(): void
    {
        $this->actingAs(User::factory()->create())->get('/admin/users')->assertForbidden();
    }

    /**
     * @param  list<string>  $recoveryCodes
     */
    private function userWithTwoFactor(array $recoveryCodes = ['code-one-1111', 'code-two-2222'], bool $admin = false): User
    {
        $user = User::factory()->when($admin, fn ($factory) => $factory->admin())->create(['password' => Hash::make(self::Password)]);
        $provider = AppAuthentication::make();
        $provider->saveSecret($user, 'JBSWY3DPEHPK3PXP');
        $provider->saveRecoveryCodes($user, $recoveryCodes);

        return $user->fresh();
    }
}
