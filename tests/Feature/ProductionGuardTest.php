<?php

namespace Tests\Feature;

use App\Providers\AppServiceProvider;
use App\Support\ProductionGuard;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Tests\TestCase;

class ProductionGuardTest extends TestCase
{
    #[Test]
    public function a_hardened_configuration_has_no_problem(): void
    {
        $this->useSafeProductionConfig();

        $this->assertSame([], ProductionGuard::problems());
        ProductionGuard::assertSafe();
    }

    #[Test]
    public function every_development_setting_is_reported(): void
    {
        $this->useSafeProductionConfig();
        config([
            'app.debug' => true,
            'app.url' => 'http://localhost',
            'session.secure' => null,
            'session.encrypt' => false,
            'auth.admin_mfa_enabled' => true,
            'auth.admin_mfa_required' => false,
            'logging.channels.single.level' => 'debug',
            'database.connections.mysql.password' => 'password',
        ]);

        $problems = implode("\n", ProductionGuard::problems());

        foreach (['APP_DEBUG', 'APP_URL', 'SESSION_SECURE_COOKIE', 'SESSION_ENCRYPT', 'ADMIN_MFA_REQUIRED', 'LOG_LEVEL', 'DB_PASSWORD'] as $setting) {
            $this->assertStringContainsString($setting, $problems);
        }
    }

    #[Test]
    public function without_two_factor_authentication_nothing_is_required_of_it(): void
    {
        $this->useSafeProductionConfig();
        config(['auth.admin_mfa_enabled' => false, 'auth.admin_mfa_required' => false]);

        $this->assertSame([], ProductionGuard::problems());
    }

    #[Test]
    public function an_empty_database_password_is_refused(): void
    {
        $this->useSafeProductionConfig();
        config(['database.connections.mysql.password' => '']);

        $this->assertStringContainsString('DB_PASSWORD', implode("\n", ProductionGuard::problems()));
    }

    #[Test]
    public function an_unsafe_configuration_makes_assert_safe_throw_with_the_reasons(): void
    {
        $this->useSafeProductionConfig();
        config(['app.debug' => true]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('APP_DEBUG must be false');

        ProductionGuard::assertSafe();
    }

    #[Test]
    public function the_web_app_refuses_to_boot_unsafe_in_production_but_the_console_does_not(): void
    {
        $this->useSafeProductionConfig();
        config(['app.debug' => true]);
        $this->app['env'] = 'production';

        // Console process (WebSocket server, scheduler, composer scripts): never blocked by the guard.
        $this->assertTrue($this->app->runningInConsole());
        (new AppServiceProvider($this->app))->boot();

        // The web app (not in console) refuses.
        (new \ReflectionProperty($this->app, 'isRunningInConsole'))->setValue($this->app, false);

        $this->expectException(RuntimeException::class);
        (new AppServiceProvider($this->app))->boot();
    }

    private function useSafeProductionConfig(): void
    {
        config([
            'app.debug' => false,
            'app.url' => 'https://panel.example.com',
            'session.secure' => true,
            'session.encrypt' => true,
            'auth.admin_mfa_enabled' => true,
            'auth.admin_mfa_required' => true,
            'logging.channels.single.level' => 'warning',
            'database.default' => 'mysql',
            'database.connections.mysql.password' => 'a-long-unique-password-4f9c',
        ]);
    }
}
