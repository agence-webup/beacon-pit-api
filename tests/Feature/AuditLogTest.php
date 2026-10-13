<?php

namespace Tests\Feature;

use App\Filament\Pages\Auth\Login;
use App\Filament\Pages\Configuration;
use App\Filament\Resources\AuditLogs\Pages\ListAuditLogs;
use App\Filament\Resources\AuthorizedSenders\Pages\ListAuthorizedSenders;
use App\Filament\Resources\Displays\Pages\EditDisplay;
use App\Filament\Resources\Users\Pages\CreateUser;
use App\Filament\Resources\Users\Pages\EditUser;
use App\Filament\Resources\Users\Pages\ListUsers;
use App\Models\Alert;
use App\Models\AuditLog;
use App\Models\AuthorizedSender;
use App\Models\Display;
use App\Models\User;
use App\Support\Audit\AuditLogger;
use App\Support\Audit\AuditPresenter;
use App\Support\Settings\Settings;
use Filament\Actions\Testing\TestAction;
use Filament\Auth\MultiFactor\App\AppAuthentication;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Livewire;
use LogicException;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Tests\TestCase;

class AuditLogTest extends TestCase
{
    use RefreshDatabase;

    private const StrongPassword = 'correct-horse-42';

    private function admin(): User
    {
        $admin = User::factory()->admin()->create(['name' => 'Ada', 'email' => 'ada@example.com']);
        $this->actingAs($admin);
        AuditLog::query()->delete();

        return $admin;
    }

    private function last(string $event): AuditLog
    {
        return AuditLog::query()->where('event', $event)->latest('id')->firstOrFail();
    }

    // --- Accounts ---

    #[Test]
    public function creating_an_account_records_who_did_it_and_never_the_password(): void
    {
        $admin = $this->admin();

        Livewire::test(CreateUser::class)
            ->fillForm(['name' => 'Camille', 'email' => 'camille@example.com', 'password' => self::StrongPassword, 'password_confirmation' => self::StrongPassword])
            ->call('create');

        $entry = $this->last('user.created');

        $this->assertSame($admin->id, $entry->user_id);
        $this->assertSame('Ada <ada@example.com>', $entry->actor);
        $this->assertSame('camille@example.com', $entry->subject_label);
        $this->assertSame('user', $entry->subject_type);
        $this->assertSame('Camille', $entry->changes['name']);
        $this->assertSame(AuditLogger::Redacted, $entry->changes['password']);
        $this->assertStringNotContainsString(self::StrongPassword, json_encode($entry->changes));
    }

    #[Test]
    public function a_web_request_records_the_address_and_the_browser(): void
    {
        $this->admin();
        // PHPUnit runs in the console: behave like a web request for this entry.
        (new \ReflectionProperty($this->app, 'isRunningInConsole'))->setValue($this->app, false);
        $this->app['request']->server->set('REMOTE_ADDR', '203.0.113.9');
        $this->app['request']->headers->set('User-Agent', 'Mozilla/5.0 test');

        AuditLogger::record('user.created', null, null, 'x');

        $entry = $this->last('user.created');
        $this->assertSame('203.0.113.9', $entry->ip_address);
        $this->assertSame('Mozilla/5.0 test', $entry->user_agent);
    }

    #[Test]
    public function changing_an_account_records_the_fields_before_and_after(): void
    {
        $this->admin();
        $user = User::factory()->create(['name' => 'Ancien', 'is_admin' => false]);

        Livewire::test(EditUser::class, ['record' => $user->getKey()])->fillForm(['name' => 'Nouveau', 'is_admin' => true])->call('save');

        $entry = $this->last('user.updated');
        $this->assertSame(['Ancien', 'Nouveau'], $entry->changes['name']);
        $this->assertSame([false, true], $entry->changes['is_admin']);
    }

    #[Test]
    public function a_password_change_is_recorded_without_either_password(): void
    {
        $this->admin();
        $user = User::factory()->create(['password' => Hash::make('old-password-123')]);

        Livewire::test(EditUser::class, ['record' => $user->getKey()])
            ->fillForm(['password' => 'brand-new-secret-77', 'password_confirmation' => 'brand-new-secret-77'])
            ->call('save');

        $entry = $this->last('user.password_changed');
        $this->assertSame([AuditLogger::Redacted, AuditLogger::Redacted], $entry->changes['password']);
        $this->assertStringNotContainsString('brand-new-secret-77', json_encode($entry->changes));
        $this->assertStringNotContainsString('$2y$', json_encode($entry->changes));
    }

    #[Test]
    public function deleting_an_account_is_recorded(): void
    {
        $this->admin();
        $user = User::factory()->create(['email' => 'gone@example.com']);

        Livewire::test(ListUsers::class)->callAction(TestAction::make('delete')->table($user));

        $this->assertSame('gone@example.com', $this->last('user.deleted')->subject_label);
    }

    #[Test]
    public function enabling_resetting_and_disabling_two_factor_are_recorded(): void
    {
        $admin = $this->admin();
        $user = User::factory()->create();
        $provider = AppAuthentication::make();

        $provider->saveSecret($user, 'JBSWY3DPEHPK3PXP');
        $this->assertSame('user.two_factor_enabled', AuditLog::query()->latest('id')->first()->event);

        Livewire::test(ListUsers::class)->callAction(TestAction::make('resetTwoFactor')->table($user->fresh()));
        $entry = $this->last('user.two_factor_disabled');

        $this->assertSame($admin->id, $entry->user_id);
        $this->assertStringNotContainsString('JBSWY3DPEHPK3PXP', json_encode(AuditLog::all()->toArray()));
    }

    // --- Keys ---

    #[Test]
    public function generating_a_sender_key_is_recorded_without_the_key(): void
    {
        $this->admin();
        $sender = AuthorizedSender::factory()->create(['name' => 'Revendeur']);
        AuditLog::query()->delete();
        $old = $sender->token_hash;

        Livewire::test(ListAuthorizedSenders::class)->callAction(TestAction::make('regenerateToken')->table($sender));

        $entry = $this->last('sender.token_generated');
        $json = json_encode($entry->changes);

        $this->assertSame('Revendeur', $entry->subject_label);
        $this->assertSame([AuditLogger::Redacted, AuditLogger::Redacted], $entry->changes['token_hash']);
        $this->assertStringNotContainsString($old, $json);
        $this->assertStringNotContainsString($sender->fresh()->token_hash, $json);
        $this->assertStringNotContainsString('lps_', $json);
    }

    #[Test]
    public function a_sender_created_from_the_command_line_is_recorded_as_the_console(): void
    {
        $this->artisan('sender:create', ['name' => 'Via CLI'])->assertSuccessful();

        $entry = $this->last('sender.created');

        $this->assertSame('console', $entry->actor);
        $this->assertNull($entry->user_id);
        $this->assertNull($entry->ip_address);
        $this->assertSame('Via CLI', $entry->subject_label);
    }

    #[Test]
    public function generating_a_display_token_and_editing_a_display_are_recorded(): void
    {
        $this->admin();
        $display = Display::factory()->create(['name' => 'Entrée', 'brightness' => 50]);
        AuditLog::query()->delete();

        $display->generateToken();
        $this->assertSame('Entrée', $this->last('display.token_generated')->subject_label);

        Livewire::test(EditDisplay::class, ['record' => $display->getKey()])->fillForm(['brightness' => 80])->call('save');
        $this->assertSame([50, 80], $this->last('display.updated')->changes['brightness']);
    }

    #[Test]
    public function what_the_raspberry_and_the_senders_update_by_themselves_is_not_logged(): void
    {
        $this->admin();
        $display = Display::factory()->create();
        $sender = AuthorizedSender::factory()->create();
        $alert = Alert::factory()->create();
        AuditLog::query()->delete();

        $display->forceFill(['last_seen_at' => now(), 'client_version' => '1.2.3', 'client_status' => ['ok' => true], 'client_status_at' => now(), 'applied_brightness' => 40, 'alert_id' => $alert->id, 'alert_signature' => '7@1791894442'])->save();
        $sender->markUsed();
        $sender->forceFill(['last_used_at' => now()])->save();

        $this->assertSame(0, AuditLog::query()->count());
    }

    // --- Configuration ---

    #[Test]
    public function changing_and_resetting_the_configuration_are_recorded(): void
    {
        $this->admin();

        Settings::set(['blink.on_ms' => 900]);
        $created = $this->last('setting.created');
        $this->assertSame('blink.on_ms', $created->subject_label);

        Settings::set(['blink.on_ms' => 1200]);
        $this->assertSame([900, 1200], $this->last('setting.updated')->changes['value']);

        Livewire::test(Configuration::class)->callAction('reset');
        $this->assertStringContainsString('blink.on_ms', $this->last('settings.reset')->subject_label);
    }

    // --- Sign-ins ---

    #[Test]
    public function sign_in_failure_success_and_sign_out_are_recorded(): void
    {
        $user = User::factory()->create(['email' => 'who@example.com', 'password' => Hash::make(self::StrongPassword)]);

        Livewire::test(Login::class)->fillForm(['email' => 'who@example.com', 'password' => 'wrong-password-0'])->call('authenticate');
        $failed = $this->last('auth.login_failed');
        $this->assertSame('who@example.com', $failed->subject_label);
        $this->assertStringNotContainsString('wrong-password-0', json_encode($failed->toArray()));

        RateLimiter::clear('livewire-rate-limiter:'.sha1(Login::class.'|authenticate|'.request()->ip()));
        Livewire::test(Login::class)->fillForm(['email' => 'who@example.com', 'password' => self::StrongPassword])->call('authenticate');
        $this->assertSame($user->id, $this->last('auth.login')->user_id);

        Auth::logout();
        $this->assertSame('who@example.com', $this->last('auth.logout')->subject_label);
    }

    #[Test]
    public function a_lockout_is_recorded_once_not_for_every_refused_attempt(): void
    {
        $user = User::factory()->create(['password' => Hash::make(self::StrongPassword)]);

        for ($i = 0; $i < Login::MaxFailures; $i++) {
            RateLimiter::clear('livewire-rate-limiter:'.sha1(Login::class.'|authenticate|'.request()->ip()));
            Livewire::test(Login::class)->fillForm(['email' => $user->email, 'password' => 'wrong-password-0'])->call('authenticate');
        }
        foreach (range(1, 3) as $ignored) {
            RateLimiter::clear('livewire-rate-limiter:'.sha1(Login::class.'|authenticate|'.request()->ip()));
            Livewire::test(Login::class)->fillForm(['email' => $user->email, 'password' => self::StrongPassword])->call('authenticate');
        }

        $this->assertSame(1, AuditLog::query()->where('event', 'auth.locked')->count());
    }

    // --- The log itself ---

    #[Test]
    public function an_entry_cannot_be_modified_or_deleted(): void
    {
        $this->admin();
        AuditLogger::record('user.created', null, null, 'x');
        $entry = AuditLog::query()->firstOrFail();

        try {
            $entry->update(['actor' => 'forged']);
            $this->fail('An entry was modified.');
        } catch (LogicException) {
        }

        try {
            $entry->delete();
            $this->fail('An entry was deleted.');
        } catch (LogicException) {
        }

        $this->assertSame(1, AuditLog::query()->count());
        $this->assertNotSame('forged', $entry->fresh()->actor);
    }

    #[Test]
    public function old_entries_are_pruned_and_recent_ones_kept(): void
    {
        $this->admin();
        config(['audit.retention_days' => 30]);
        AuditLog::query()->create(['actor' => 'a', 'event' => 'user.created', 'created_at' => now()->subDays(31)]);
        AuditLog::query()->create(['actor' => 'a', 'event' => 'user.created', 'created_at' => now()->subDays(5)]);

        $this->artisan('model:prune', ['--model' => [AuditLog::class]])->assertSuccessful();

        $this->assertSame(1, AuditLog::query()->count());
    }

    #[Test]
    public function a_failure_to_write_an_entry_never_breaks_the_action(): void
    {
        $this->admin();
        AuditLog::creating(fn () => throw new RuntimeException('audit store down'));
        $this->withoutExceptionHandling();

        try {
            $user = User::factory()->create();
        } finally {
            AuditLog::clearBootedModels();
        }

        $this->assertNotNull($user->fresh());
    }

    #[Test]
    public function no_entry_ever_contains_a_secret(): void
    {
        $this->admin();
        $user = User::factory()->create(['password' => Hash::make(self::StrongPassword)]);
        AppAuthentication::make()->saveSecret($user, 'JBSWY3DPEHPK3PXP');
        AppAuthentication::make()->saveRecoveryCodes($user, ['recovery-aaaa-1111']);
        $sender = AuthorizedSender::factory()->create();
        $plain = $sender->generateToken();
        $display = Display::factory()->create();
        $displayPlain = $display->generateToken();

        $everything = json_encode(AuditLog::all()->toArray());

        foreach ([self::StrongPassword, 'JBSWY3DPEHPK3PXP', 'recovery-aaaa-1111', $plain, $displayPlain, $sender->fresh()->token_hash, $display->fresh()->token_hash, $user->fresh()->password] as $secret) {
            $this->assertStringNotContainsString($secret, $everything);
        }
    }

    // --- Access ---

    #[Test]
    public function only_an_administrator_reads_the_log_and_it_is_read_only(): void
    {
        $this->get('/admin/audit-logs')->assertRedirect(route('filament.admin.auth.login'));

        $this->actingAs(User::factory()->create());
        $this->get('/admin/audit-logs')->assertForbidden();
        $this->get('/admin')->assertDontSee('/admin/audit-logs');

        $this->actingAs(User::factory()->admin()->create());
        $this->get('/admin/audit-logs')->assertOk();
        $this->get('/admin/audit-logs/create')->assertNotFound();
    }

    #[Test]
    public function an_administrator_finds_the_log_in_the_menu(): void
    {
        $this->actingAs(User::factory()->admin()->create());

        $this->get('/admin')->assertSee('/admin/audit-logs');
    }

    #[Test]
    public function the_list_shows_entries_with_their_details_and_filters_by_action(): void
    {
        $this->admin();
        AuditLogger::record('user.created', null, ['name' => 'Camille'], 'camille@example.com');
        AuditLogger::record('sender.deleted', null, null, 'Vieux revendeur');
        $entries = AuditLog::query()->orderBy('id')->get();

        Livewire::test(ListAuditLogs::class)
            ->assertCanSeeTableRecords($entries)
            ->assertSee('Utilisateur créé')
            ->filterTable('event', ['sender.deleted'])
            ->assertCanSeeTableRecords($entries->where('event', 'sender.deleted'))
            ->assertCanNotSeeTableRecords($entries->where('event', 'user.created'))
            ->mountTableAction('details', $entries->firstWhere('event', 'sender.deleted'))
            ->assertSee('Vieux revendeur');
    }

    #[Test]
    public function the_details_read_in_words_not_as_columns(): void
    {
        $admin = $this->admin();
        $display = Display::factory()->for($admin)->create(['name' => 'Entrée', 'brightness' => 50, 'enabled' => true]);
        AuditLog::query()->delete();

        Livewire::test(EditDisplay::class, ['record' => $display->getKey()])
            ->fillForm(['brightness' => 80, 'enabled' => false, 'transition_type' => 'slide'])
            ->call('save');
        $display->generateToken();

        $this->assertSame('Activé, Luminosité, Transition', AuditPresenter::summary($this->last('display.updated')));

        Livewire::test(ListAuditLogs::class)
            ->assertSee('Activé, Luminosité, Transition')
            ->mountTableAction('details', $this->last('display.updated'))
            ->assertMountedActionModalSee(['Ce qui a changé', 'Luminosité', '50 %', '80 %', 'Oui', 'Non', 'Glissement'])
            ->assertMountedActionModalDontSee(['brightness', 'transition_type']);

        $this->assertSame(
            'modifié (valeur secrète, jamais enregistrée)',
            AuditPresenter::value($this->last('display.token_generated'), 'token_hash', AuditLogger::Redacted),
        );
    }

    #[Test]
    public function a_setting_is_named_as_on_the_configuration_page(): void
    {
        $this->admin();

        Settings::set(['transition.type' => 'fade']);
        Settings::set(['transition.type' => 'slide']);
        $updated = $this->last('setting.updated');

        $this->assertSame('Transition par défaut', AuditPresenter::subject($updated));
        $this->assertSame('Fondu', AuditPresenter::value($updated, 'value', 'fade'));
        $this->assertSame('Glissement', AuditPresenter::value($updated, 'value', 'slide'));

        Livewire::test(Configuration::class)->callAction('reset');
        $reset = $this->last('settings.reset');

        $this->assertStringContainsString('Transition par défaut', AuditPresenter::subject($reset));
        $this->assertSame('Transition par défaut', AuditPresenter::field($reset, 'transition.type'));
    }

    #[Test]
    public function the_browser_is_named_and_the_full_string_kept(): void
    {
        $chrome = 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/155.0.0.0 Safari/537.36';
        $firefox = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64; rv:140.0) Gecko/20100101 Firefox/140.0';

        $this->assertSame('Chrome 155 sur macOS', AuditPresenter::browser($chrome));
        $this->assertSame('Firefox 140 sur Windows', AuditPresenter::browser($firefox));
        $this->assertNull(AuditPresenter::browser(null));
    }
}
