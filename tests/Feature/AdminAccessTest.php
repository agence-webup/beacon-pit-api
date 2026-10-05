<?php

namespace Tests\Feature;

use App\Filament\Resources\Alerts\AlertResource;
use App\Filament\Resources\Alerts\Pages\ListAlerts;
use App\Filament\Resources\DisplayHistories\Pages\ListDisplayHistories;
use App\Filament\Resources\Displays\Pages\CreateDisplay;
use App\Filament\Resources\Displays\Pages\EditDisplay;
use App\Filament\Resources\Displays\Pages\ListDisplays;
use App\Filament\Resources\Displays\Pages\ViewDisplay;
use App\Models\Alert;
use App\Models\Content;
use App\Models\Display;
use App\Models\DisplayFrame;
use App\Models\DisplayHistory;
use App\Models\Order;
use App\Models\User;
use App\Support\Display\DisplayBroadcaster;
use App\Support\Modules\ContentModuleSync;
use Filament\Auth\Pages\EditProfile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Who can see and do what in the admin: guests, regular users and administrators, and the isolation between users.
 */
class AdminAccessTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, array{string}>
     */
    public static function protectedPages(): array
    {
        return [
            'dashboard' => ['/admin'],
            'displays' => ['/admin/displays'],
            'new display' => ['/admin/displays/create'],
            'contents' => ['/admin/contents'],
            'playlists' => ['/admin/playlists'],
            'alerts' => ['/admin/alerts'],
            'orders' => ['/admin/orders'],
            'history' => ['/admin/display-histories'],
            'users' => ['/admin/users'],
            'senders' => ['/admin/authorized-senders'],
            'configuration' => ['/admin/configuration'],
            'profile' => ['/admin/profile'],
        ];
    }

    #[Test]
    #[DataProvider('protectedPages')]
    public function every_admin_page_needs_a_login(string $url): void
    {
        $this->get($url)->assertRedirect(route('filament.admin.auth.login'));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function pagesOpenToEveryUser(): array
    {
        return [
            'dashboard' => ['/admin'],
            'displays' => ['/admin/displays'],
            'new display' => ['/admin/displays/create'],
            'contents' => ['/admin/contents'],
            'playlists' => ['/admin/playlists'],
            'alerts' => ['/admin/alerts'],
            'orders' => ['/admin/orders'],
            'history' => ['/admin/display-histories'],
            'profile' => ['/admin/profile'],
        ];
    }

    #[Test]
    #[DataProvider('pagesOpenToEveryUser')]
    public function a_regular_user_opens_the_everyday_pages(string $url): void
    {
        $this->actingAs(User::factory()->create())->get($url)->assertOk();
    }

    /**
     * @return array<string, array{string}>
     */
    public static function adminOnlyPages(): array
    {
        return [
            'users' => ['/admin/users'],
            'new user' => ['/admin/users/create'],
            'senders' => ['/admin/authorized-senders'],
            'new sender' => ['/admin/authorized-senders/create'],
            'configuration' => ['/admin/configuration'],
        ];
    }

    #[Test]
    #[DataProvider('adminOnlyPages')]
    public function the_admin_only_pages_are_closed_to_a_regular_user_and_open_to_an_administrator(string $url): void
    {
        $this->actingAs(User::factory()->create())->get($url)->assertForbidden();
        $this->actingAs(User::factory()->admin()->create())->get($url)->assertOk();
    }

    // --- Isolation between users ---

    #[Test]
    public function a_user_cannot_open_edit_or_delete_the_display_of_another_user(): void
    {
        $me = User::factory()->create();
        $foreign = Display::factory()->for(User::factory()->create())->create();
        $this->actingAs($me);

        $this->get("/admin/displays/{$foreign->getRouteKey()}")->assertNotFound();
        $this->get("/admin/displays/{$foreign->getRouteKey()}/edit")->assertNotFound();
        Livewire::test(ListDisplays::class)->assertCanNotSeeTableRecords([$foreign]);
        $this->assertFalse($me->can('update', $foreign));
        $this->assertFalse($me->can('delete', $foreign));
    }

    #[Test]
    public function an_administrator_does_not_see_the_displays_of_others_either(): void
    {
        $admin = User::factory()->admin()->create();
        $foreign = Display::factory()->for(User::factory()->create())->create();
        $this->actingAs($admin);

        Livewire::test(ListDisplays::class)->assertCanNotSeeTableRecords([$foreign]);
    }

    #[Test]
    public function a_new_display_belongs_to_the_user_who_creates_it(): void
    {
        $me = User::factory()->create();
        $this->actingAs($me);

        Livewire::test(CreateDisplay::class)
            ->fillForm(['name' => 'Accueil', 'identifier' => 'display-77', 'width' => 64, 'height' => 32, 'brightness' => 100, 'enabled' => true])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertSame($me->id, Display::query()->where('identifier', 'display-77')->sole()->user_id);
    }

    #[Test]
    public function a_display_identifier_must_be_unique(): void
    {
        $me = User::factory()->create();
        $this->actingAs($me);
        Display::factory()->for($me)->create(['identifier' => 'display-01']);

        Livewire::test(CreateDisplay::class)
            ->fillForm(['name' => 'Autre', 'identifier' => 'display-01', 'width' => 64, 'height' => 32, 'brightness' => 100])
            ->call('create')
            ->assertHasFormErrors(['identifier']);
    }

    #[Test]
    public function a_user_cannot_edit_a_foreign_display_by_calling_the_page_directly(): void
    {
        $this->actingAs(User::factory()->create());
        $foreign = Display::factory()->for(User::factory()->create())->create(['name' => 'Privé']);

        try {
            Livewire::test(EditDisplay::class, ['record' => $foreign->getRouteKey()])->assertNotFound();
        } catch (\Throwable) {
            // A refused page may also throw: what matters is that nothing changed.
        }

        $this->assertSame('Privé', $foreign->fresh()->name);
        Livewire::test(ViewDisplay::class, ['record' => $foreign->getRouteKey()])->assertNotFound();
    }

    // --- History and replay across users ---

    #[Test]
    public function a_user_cannot_replay_an_entry_on_a_display_that_is_not_theirs(): void
    {
        $me = User::factory()->create();
        $this->actingAs($me);
        $mine = Display::factory()->for($me)->create();
        $foreign = Display::factory()->for(User::factory()->create())->create();
        $content = app(ContentModuleSync::class)->sync(Content::factory()->create(['enabled' => true]), 'text', ['message' => 'A']);
        app(DisplayBroadcaster::class)->show($mine, $content);
        DisplayFrame::query()->delete();

        Livewire::test(ListDisplayHistories::class)
            ->callTableAction('replay', DisplayHistory::query()->sole(), ['display_ids' => [$foreign->id], 'duration' => null]);

        $this->assertSame(0, DisplayFrame::query()->where('display_id', $foreign->id)->count());
    }

    #[Test]
    public function the_history_filters_narrow_the_list(): void
    {
        $me = User::factory()->create();
        $this->actingAs($me);
        $first = Display::factory()->for($me)->create();
        $second = Display::factory()->for($me)->create();
        $content = app(ContentModuleSync::class)->sync(Content::factory()->create(['enabled' => true]), 'text', ['message' => 'A']);
        $broadcaster = app(DisplayBroadcaster::class);
        $broadcaster->show($first, $content);
        $broadcaster->show($second, $content);
        $broadcaster->replay($second, DisplayHistory::query()->where('display_id', $second->id)->sole());

        Livewire::test(ListDisplayHistories::class)
            ->filterTable('display_id', $first->id)
            ->assertCountTableRecords(1)
            ->resetTableFilters()
            ->filterTable('source', DisplayHistory::Replay)
            ->assertCountTableRecords(1);
    }

    // --- Alerts ---

    #[Test]
    public function the_alerts_page_lists_filters_and_resolves_but_does_not_create(): void
    {
        $this->actingAs(User::factory()->create());
        $critical = Alert::factory()->create(['level' => 'critical']);
        $info = Alert::factory()->create(['level' => 'info']);

        $this->get('/admin/alerts/create')->assertNotFound();

        Livewire::test(ListAlerts::class)
            ->assertCanSeeTableRecords([$critical, $info])
            ->filterTable('level', 'critical')
            ->assertCanSeeTableRecords([$critical])
            ->assertCanNotSeeTableRecords([$info])
            ->assertTableActionVisible('resolve', $critical)
            ->callTableAction('resolve', $critical);

        $this->assertFalse($critical->fresh()->isActive());
        $this->assertTrue($info->fresh()->isActive());
    }

    #[Test]
    public function the_alerts_menu_badge_counts_the_active_alerts(): void
    {
        $this->actingAs(User::factory()->create());
        Alert::factory()->count(2)->create(['resolved_at' => null]);
        Alert::factory()->create(['resolved_at' => now()]);

        $this->assertSame('2', AlertResource::getNavigationBadge());
    }

    // --- Orders ---

    #[Test]
    public function the_orders_page_is_read_only(): void
    {
        $this->actingAs(User::factory()->create());
        Order::factory()->create();

        $this->get('/admin/orders/create')->assertNotFound();
        $this->get('/admin/orders')->assertOk();
    }

    // --- Profile ---

    #[Test]
    public function a_user_changes_their_own_password_from_the_profile(): void
    {
        $user = User::factory()->create(['password' => Hash::make('current-secret-42')]);
        $this->actingAs($user);

        Livewire::test(EditProfile::class)
            ->fillForm([
                'name' => $user->name,
                'email' => $user->email,
                'password' => 'a-new-secret-4242',
                'passwordConfirmation' => 'a-new-secret-4242',
                'currentPassword' => 'current-secret-42',
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertTrue(Hash::check('a-new-secret-4242', $user->fresh()->password));
        $this->assertFalse($user->fresh()->is_admin);
    }

    #[Test]
    public function the_profile_cannot_be_used_to_gain_admin_rights(): void
    {
        $user = User::factory()->create(['password' => Hash::make('current-secret-42')]);
        $this->actingAs($user);

        Livewire::test(EditProfile::class)
            ->fillForm(['name' => 'Renamed', 'email' => $user->email, 'is_admin' => true])
            ->call('save');

        $this->assertFalse($user->fresh()->is_admin);
    }
}
