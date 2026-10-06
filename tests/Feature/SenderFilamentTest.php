<?php

namespace Tests\Feature;

use App\Filament\Resources\Alerts\Pages\ListAlerts;
use App\Filament\Resources\AuthorizedSenders\Pages\CreateAuthorizedSender;
use App\Filament\Resources\AuthorizedSenders\Pages\EditAuthorizedSender;
use App\Filament\Resources\AuthorizedSenders\Pages\ListAuthorizedSenders;
use App\Filament\Resources\Orders\Pages\ListOrders;
use App\Models\Alert;
use App\Models\AuthorizedSender;
use App\Models\Order;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class SenderFilamentTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::factory()->admin()->create());
    }

    #[Test]
    public function the_pages_are_reachable_from_the_admin(): void
    {
        foreach (['authorized-senders', 'orders', 'alerts'] as $path) {
            $this->get("/admin/{$path}")->assertOk();
        }
    }

    #[Test]
    public function a_sender_is_created_with_a_working_key_that_is_only_stored_hashed(): void
    {
        Livewire::test(CreateAuthorizedSender::class)
            ->fillForm([
                'name' => 'Revendeur Lyon',
                'identifier' => 'revendeur-lyon',
                'type' => 'reseller',
                'abilities' => ['orders'],
                'enabled' => true,
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $sender = AuthorizedSender::query()->sole();
        $this->assertTrue(AuthorizedSender::findByToken((string) session('token_reveal.token'))?->is($sender));
        $this->assertNotNull($sender->token_prefix);
        $this->assertSame(['orders'], $sender->abilities);
        $this->assertSame(64, strlen($sender->token_hash));
    }

    #[Test]
    public function a_sender_needs_at_least_one_ability_and_a_unique_identifier(): void
    {
        AuthorizedSender::factory()->create(['identifier' => 'taken']);

        Livewire::test(CreateAuthorizedSender::class)
            ->fillForm(['name' => 'X', 'identifier' => 'taken', 'type' => 'other', 'abilities' => []])
            ->call('create')
            ->assertHasFormErrors(['identifier' => 'unique', 'abilities' => 'required']);
    }

    #[Test]
    public function regenerating_the_key_replaces_the_old_one(): void
    {
        $sender = AuthorizedSender::factory()->create();
        $old = $sender->generateToken();

        Livewire::test(ListAuthorizedSenders::class)
            ->callAction(TestAction::make('regenerateToken')->table($sender))
            ->assertDispatched('token-generated');

        $this->assertNull(AuthorizedSender::findByToken($old));
    }

    #[Test]
    public function the_key_start_is_kept_to_tell_keys_apart_and_the_edit_form_can_regenerate_it(): void
    {
        $sender = AuthorizedSender::factory()->create();
        $token = $sender->generateToken();

        $this->assertSame(substr($token, 0, 10), $sender->token_prefix);
        $this->assertSame(substr($token, 0, 10).str_repeat('*', 42), $sender->maskedToken());

        Livewire::test(ListAuthorizedSenders::class)->assertSee($sender->maskedToken());

        Livewire::test(EditAuthorizedSender::class, ['record' => $sender->getKey()])
            ->assertFormSet(['token_prefix' => $sender->maskedToken()])
            ->callAction(TestAction::make('regenerateToken')->schemaComponent('token_actions'))
            ->assertDispatched('token-generated');

        $this->assertNotSame($sender->token_prefix, $sender->fresh()->token_prefix);
    }

    #[Test]
    public function a_sender_can_be_disabled_from_its_form(): void
    {
        $sender = AuthorizedSender::factory()->create(['enabled' => true]);
        $token = $sender->generateToken();

        Livewire::test(EditAuthorizedSender::class, ['record' => $sender->getKey()])
            ->fillForm(['enabled' => false])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->withToken($token)->postJson('/api/alerts', [])->assertUnauthorized();
    }

    #[Test]
    public function orders_are_listed_read_only(): void
    {
        $orders = Order::factory()->count(2)->create();

        Livewire::test(ListOrders::class)->assertCanSeeTableRecords($orders);
        $this->get('/admin/orders/create')->assertNotFound();
    }

    #[Test]
    public function alerts_are_listed_active_first_and_can_be_resolved(): void
    {
        $active = Alert::factory()->create();
        $resolved = Alert::factory()->create(['resolved_at' => now()]);

        Livewire::test(ListAlerts::class)
            ->assertCanSeeTableRecords([$active])
            ->assertCanNotSeeTableRecords([$resolved])
            ->callAction(TestAction::make('resolve')->table($active))
            ->assertCanNotSeeTableRecords([$active]);

        $this->assertFalse($active->fresh()->isActive());
    }
}
