<?php

namespace Tests\Feature;

use App\Filament\Resources\Users\Pages\ListUsers;
use App\Models\User;
use Filament\Auth\MultiFactor\App\AppAuthentication;
use Filament\Auth\Pages\Login;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * The two-factor authentication is built but switched off (ADMIN_MFA_ENABLED=false, the default). The panel registers
 * its providers at boot, so the switch must be in the environment before the app starts.
 */
class TwoFactorDisabledTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        $_ENV['ADMIN_MFA_ENABLED'] = $_SERVER['ADMIN_MFA_ENABLED'] = 'false';
        $_ENV['ADMIN_MFA_REQUIRED'] = $_SERVER['ADMIN_MFA_REQUIRED'] = 'true';

        parent::setUp();
    }

    protected function tearDown(): void
    {
        parent::tearDown();

        $_ENV['ADMIN_MFA_ENABLED'] = $_SERVER['ADMIN_MFA_ENABLED'] = 'true';
        unset($_ENV['ADMIN_MFA_REQUIRED'], $_SERVER['ADMIN_MFA_REQUIRED']);
    }

    #[Test]
    public function the_panel_offers_no_second_factor_and_requires_none_even_if_asked(): void
    {
        $this->assertFalse(config('auth.admin_mfa_enabled'));
        $this->assertFalse(config('auth.admin_mfa_required'), 'REQUIRED means nothing while the feature is off');
        $this->assertSame([], Filament::getPanel('admin')->getMultiFactorAuthenticationProviders());
        $this->assertFalse(Filament::getPanel('admin')->isMultiFactorAuthenticationRequired());
    }

    #[Test]
    public function an_account_without_it_uses_the_admin_at_once(): void
    {
        $this->actingAs(User::factory()->admin()->create())->get('/admin')->assertOk();
    }

    #[Test]
    public function signing_in_asks_for_the_password_only_even_for_an_account_that_had_set_it_up(): void
    {
        $user = User::factory()->create(['password' => Hash::make('correct-horse-42')]);
        AppAuthentication::make()->saveSecret($user, 'JBSWY3DPEHPK3PXP');

        Livewire::test(Login::class)->fillForm(['email' => $user->email, 'password' => 'correct-horse-42'])->call('authenticate');

        $this->assertAuthenticatedAs($user);
    }

    #[Test]
    public function the_profile_has_no_set_up_and_the_users_list_no_two_factor_column_or_action(): void
    {
        $admin = User::factory()->admin()->create();
        $other = User::factory()->create();
        AppAuthentication::make()->saveSecret($other, 'JBSWY3DPEHPK3PXP');

        $this->actingAs($admin)->get('/admin/profile')->assertOk()->assertDontSee('authentification à deux facteurs', false)->assertDontSee('multi-factor', false);

        Livewire::test(ListUsers::class)
            ->assertTableColumnHidden('app_authentication_secret')
            ->assertTableActionHidden('resetTwoFactor', $other->fresh());
    }
}
