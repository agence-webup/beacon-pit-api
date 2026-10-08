<?php

namespace Tests\Feature;

use App\Filament\Resources\AuthorizedSenders\Pages\CreateAuthorizedSender;
use App\Filament\Resources\AuthorizedSenders\Pages\EditAuthorizedSender;
use App\Filament\Resources\AuthorizedSenders\Pages\ListAuthorizedSenders;
use App\Filament\Resources\AuthorizedSenders\Schemas\AuthorizedSenderForm;
use App\Models\AuthorizedSender;
use App\Models\Display;
use App\Models\User;
use App\Support\Display\DisplayWebSocketSession;
use App\Support\SenderAbility;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class TokenLifecycleTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array{AuthorizedSender, string}
     */
    private function sender(array $attributes = []): array
    {
        $sender = AuthorizedSender::factory()->allowing([SenderAbility::Alerts])->create($attributes);

        return [$sender, $sender->generateToken()];
    }

    // --- Sender key expiry ---

    #[Test]
    public function a_new_key_expires_after_the_configured_lifetime(): void
    {
        $this->freezeTime();
        config(['senders.key_lifetime_days' => 30]);

        [$sender] = $this->sender();

        $this->assertSame(now()->addDays(30)->getTimestamp(), $sender->fresh()->token_expires_at->getTimestamp());
    }

    #[Test]
    public function a_lifetime_of_zero_means_the_key_never_expires(): void
    {
        config(['senders.key_lifetime_days' => 0]);

        [$sender] = $this->sender();

        $this->assertNull($sender->token_expires_at);
    }

    #[Test]
    public function an_expired_key_is_refused_and_a_regenerated_one_works(): void
    {
        $this->freezeTime();
        [$sender, $token] = $this->sender();
        $sender->forceFill(['token_expires_at' => now()->addDay()])->save();

        $this->withToken($token)->postJson('/api/alerts', [])->assertUnprocessable();

        $this->travel(2)->days();
        $this->withToken($token)->postJson('/api/alerts', [])->assertUnauthorized();

        $new = $sender->fresh()->generateToken();
        $this->withToken($new)->postJson('/api/alerts', [])->assertUnprocessable();
    }

    #[Test]
    public function a_key_with_no_expiry_date_keeps_working(): void
    {
        [$sender, $token] = $this->sender();
        $sender->forceFill(['token_expires_at' => null])->save();

        $this->travel(10)->years();

        $this->assertNotNull(AuthorizedSender::findByToken($token));
    }

    #[Test]
    public function the_expiry_is_flagged_in_the_admin_when_close_or_passed(): void
    {
        $this->freezeTime();
        [$soon] = $this->sender();
        $soon->forceFill(['token_expires_at' => now()->addDays(10)])->save();
        [$far] = $this->sender();
        $far->forceFill(['token_expires_at' => now()->addDays(200)])->save();
        [$expired] = $this->sender();
        $expired->forceFill(['token_expires_at' => now()->subDay()])->save();

        $this->assertTrue($soon->fresh()->tokenExpiresSoon());
        $this->assertFalse($far->fresh()->tokenExpiresSoon());
        $this->assertTrue($expired->fresh()->tokenHasExpired());
        $this->assertFalse($soon->fresh()->tokenHasExpired());
    }

    // --- Rotation with a grace period ---

    #[Test]
    public function without_a_grace_period_the_old_key_stops_at_once(): void
    {
        [$sender, $old] = $this->sender();
        $sender->generateToken();

        $this->assertNull(AuthorizedSender::findByToken($old));
    }

    #[Test]
    public function with_a_grace_period_both_keys_work_then_only_the_new_one(): void
    {
        $this->freezeTime();
        [$sender, $old] = $this->sender();
        $new = $sender->generateToken(keepPreviousFor: 60);

        $this->withToken($old)->postJson('/api/alerts', [])->assertUnprocessable();
        $this->withToken($new)->postJson('/api/alerts', [])->assertUnprocessable();

        $this->travel(61)->minutes();

        $this->withToken($old)->postJson('/api/alerts', [])->assertUnauthorized();
        $this->withToken($new)->postJson('/api/alerts', [])->assertUnprocessable();
    }

    #[Test]
    public function a_second_rotation_forgets_the_key_before_the_previous_one(): void
    {
        [$sender, $first] = $this->sender();
        $second = $sender->generateToken(keepPreviousFor: 60);
        $third = $sender->generateToken(keepPreviousFor: 60);

        $this->assertNull(AuthorizedSender::findByToken($first));
        $this->assertNotNull(AuthorizedSender::findByToken($second));
        $this->assertNotNull(AuthorizedSender::findByToken($third));
    }

    #[Test]
    public function the_grace_key_of_a_disabled_sender_is_still_refused(): void
    {
        [$sender, $old] = $this->sender();
        $sender->generateToken(keepPreviousFor: 60);
        $sender->update(['enabled' => false]);

        $this->withToken($old)->postJson('/api/alerts', [])->assertUnauthorized();
    }

    #[Test]
    public function the_admin_can_keep_the_old_key_valid_while_regenerating(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        [$sender, $old] = $this->sender();

        Livewire::test(ListAuthorizedSenders::class)
            ->callAction(TestAction::make('regenerateToken')->table($sender), data: ['keep_previous' => true])
            ->assertDispatched('token-generated');

        $this->assertNotNull(AuthorizedSender::findByToken($old));
        $this->assertNotNull($sender->fresh()->previous_token_expires_at);
    }

    // --- Allowed addresses ---

    #[Test]
    public function without_a_list_any_address_is_accepted(): void
    {
        [, $token] = $this->sender();

        $this->withToken($token)->postJson('/api/alerts', [])->assertUnprocessable();
    }

    #[Test]
    public function a_listed_address_or_range_is_accepted_and_others_are_refused(): void
    {
        [, $token] = $this->sender(['allowed_ips' => ['203.0.113.7', '198.51.100.0/24']]);

        $this->withToken($token)->withServerVariables(['REMOTE_ADDR' => '203.0.113.7'])->postJson('/api/alerts', [])->assertUnprocessable();
        $this->withToken($token)->withServerVariables(['REMOTE_ADDR' => '198.51.100.77'])->postJson('/api/alerts', [])->assertUnprocessable();
        $this->withToken($token)->withServerVariables(['REMOTE_ADDR' => '203.0.113.8'])->postJson('/api/alerts', [])->assertForbidden();
        $this->withToken($token)->withServerVariables(['REMOTE_ADDR' => '198.51.101.1'])->postJson('/api/alerts', [])->assertForbidden();
    }

    #[Test]
    public function the_address_list_is_checked_on_every_endpoint(): void
    {
        $sender = AuthorizedSender::factory()->create(['allowed_ips' => ['203.0.113.7']]);
        $token = $sender->generateToken();

        foreach (['alerts', 'orders', 'consumption', 'domotics', 'pixel-art'] as $endpoint) {
            $this->withToken($token)->withServerVariables(['REMOTE_ADDR' => '192.0.2.1'])->postJson("/api/{$endpoint}", [])->assertForbidden();
        }
    }

    #[Test]
    public function ipv6_addresses_and_ranges_are_supported(): void
    {
        [, $token] = $this->sender(['allowed_ips' => ['2001:db8::/32']]);

        $this->withToken($token)->withServerVariables(['REMOTE_ADDR' => '2001:db8::5'])->postJson('/api/alerts', [])->assertUnprocessable();
        $this->withToken($token)->withServerVariables(['REMOTE_ADDR' => '2001:db9::5'])->postJson('/api/alerts', [])->assertForbidden();
    }

    #[Test]
    public function a_spoofed_forwarded_header_does_not_get_a_forbidden_address_in(): void
    {
        [, $token] = $this->sender(['allowed_ips' => ['203.0.113.7']]);

        $this->withToken($token)
            ->withServerVariables(['REMOTE_ADDR' => '192.0.2.1'])
            ->postJson('/api/alerts', [], ['X-Forwarded-For' => '203.0.113.7'])
            ->assertForbidden();
    }

    #[Test]
    public function a_wrong_key_is_refused_before_the_address_is_looked_at(): void
    {
        $this->sender(['allowed_ips' => ['203.0.113.7']]);

        $this->withToken('nope')->withServerVariables(['REMOTE_ADDR' => '192.0.2.1'])->postJson('/api/alerts', [])->assertUnauthorized();
    }

    /**
     * @return array<string, array{string, bool}>
     */
    public static function addresses(): array
    {
        return [
            'ipv4' => ['203.0.113.7', true],
            'ipv4 range' => ['203.0.113.0/24', true],
            'ipv6' => ['2001:db8::1', true],
            'ipv6 range' => ['2001:db8::/32', true],
            'range too wide' => ['203.0.113.0/33', false],
            'not a number' => ['203.0.113.0/abc', false],
            'a name' => ['example.com', false],
            'wrong octet' => ['999.1.1.1', false],
            'empty' => ['', false],
        ];
    }

    #[Test]
    #[DataProvider('addresses')]
    public function the_form_accepts_only_addresses_and_ranges(string $value, bool $valid): void
    {
        $this->assertSame($valid, AuthorizedSenderForm::isAddressOrRange($value));
    }

    #[Test]
    public function the_admin_stores_the_list_and_the_expiry_of_a_sender(): void
    {
        $this->actingAs(User::factory()->admin()->create());

        Livewire::test(CreateAuthorizedSender::class)
            ->fillForm(['name' => 'Revendeur', 'identifier' => 'revendeur', 'type' => 'reseller', 'abilities' => ['orders'], 'allowed_ips' => ['203.0.113.7', '198.51.100.0/24']])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertSame(['203.0.113.7', '198.51.100.0/24'], AuthorizedSender::query()->where('identifier', 'revendeur')->firstOrFail()->allowed_ips);

        $sender = AuthorizedSender::query()->where('identifier', 'revendeur')->firstOrFail();
        Livewire::test(EditAuthorizedSender::class, ['record' => $sender->getKey()])
            ->fillForm(['token_expires_at' => '2030-01-15 12:00:00'])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame('2030', $sender->fresh()->token_expires_at->format('Y'));
    }

    #[Test]
    public function the_admin_refuses_a_value_that_is_not_an_address(): void
    {
        $this->actingAs(User::factory()->admin()->create());

        Livewire::test(CreateAuthorizedSender::class)
            ->fillForm(['name' => 'Revendeur', 'identifier' => 'revendeur', 'type' => 'reseller', 'abilities' => ['orders'], 'allowed_ips' => ['example.com']])
            ->call('create')
            ->assertHasFormErrors(['allowed_ips.0']);
    }

    #[Test]
    public function the_command_creates_a_sender_limited_to_addresses_and_rejects_bad_ones(): void
    {
        $this->artisan('sender:create', ['name' => 'Limité', '--ip' => ['203.0.113.7']])->assertSuccessful();
        $this->assertSame(['203.0.113.7'], AuthorizedSender::query()->where('identifier', 'limite')->firstOrFail()->allowed_ips);

        $this->artisan('sender:create', ['name' => 'Mauvais', '--ip' => ['example.com']])->assertFailed();
        $this->assertDatabaseMissing('authorized_senders', ['identifier' => 'mauvais']);
    }

    // --- Display token expiry ---

    #[Test]
    public function a_display_token_never_expires_by_default(): void
    {
        $display = Display::factory()->create();
        $display->generateToken();

        $this->assertNull($display->fresh()->token_expires_at);
    }

    #[Test]
    public function a_display_token_gets_the_configured_lifetime(): void
    {
        $this->freezeTime();
        config(['display.token_lifetime_days' => 90]);
        $display = Display::factory()->create();
        $display->generateToken();

        $this->assertSame(now()->addDays(90)->getTimestamp(), $display->fresh()->token_expires_at->getTimestamp());
    }

    #[Test]
    public function an_expired_display_token_is_refused_at_hello_and_a_new_one_works(): void
    {
        $this->freezeTime();
        $display = Display::factory()->create(['identifier' => 'panel-1', 'enabled' => true]);
        $token = $display->generateToken();
        $display->forceFill(['token_expires_at' => now()->addHour()])->save();

        $this->assertTrue($this->hello('panel-1', $token));

        $this->travel(2)->hours();
        $this->assertFalse($this->hello('panel-1', $token));

        $fresh = $display->fresh()->generateToken();
        $this->assertTrue($this->hello('panel-1', $fresh));
    }

    private function hello(string $identifier, string $token): bool
    {
        $session = new DisplayWebSocketSession;
        $session->receive(['type' => 'hello', 'protocol_version' => 1, 'identifier' => $identifier, 'token' => $token]);

        return $session->isAuthenticated();
    }
}
