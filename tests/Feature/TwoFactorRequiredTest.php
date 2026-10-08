<?php

namespace Tests\Feature;

use App\Models\User;
use Filament\Auth\MultiFactor\App\AppAuthentication;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * The panel registers its set-up routes at boot, so the requirement must be in the environment before the app starts.
 */
class TwoFactorRequiredTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        $_ENV['ADMIN_MFA_REQUIRED'] = $_SERVER['ADMIN_MFA_REQUIRED'] = 'true';

        parent::setUp();
    }

    protected function tearDown(): void
    {
        parent::tearDown();

        unset($_ENV['ADMIN_MFA_REQUIRED'], $_SERVER['ADMIN_MFA_REQUIRED']);
    }

    #[Test]
    public function an_account_without_it_is_sent_to_the_set_up_page_and_cannot_use_the_admin(): void
    {
        $this->assertTrue(config('auth.admin_mfa_required'));
        $user = User::factory()->admin()->create();

        $this->actingAs($user)->get('/admin')->assertRedirect(Filament::getPanel('admin')->getSetUpRequiredMultiFactorAuthenticationUrl());
        $this->actingAs($user)->get('/admin/users')->assertRedirect(Filament::getPanel('admin')->getSetUpRequiredMultiFactorAuthenticationUrl());
    }

    #[Test]
    public function an_account_that_has_it_reaches_the_admin(): void
    {
        $user = User::factory()->create();
        AppAuthentication::make()->saveSecret($user, 'JBSWY3DPEHPK3PXP');

        $this->actingAs($user->fresh())->get('/admin')->assertOk();
    }
}
