<?php

namespace Tests\Feature;

use App\Filament\Resources\Displays\Pages\CreateDisplay;
use App\Filament\Resources\Displays\Pages\EditDisplay;
use App\Filament\Resources\Displays\Pages\ListDisplays;
use App\Filament\Resources\Displays\Pages\ViewDisplay;
use App\Models\Display;
use App\Models\User;
use Filament\Actions\DeleteAction;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class DisplayFilamentTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function guest_is_redirected_from_admin_to_login(): void
    {
        $this->get('/admin')->assertRedirect('/admin/login');
    }

    #[Test]
    public function authenticated_user_can_access_admin(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get('/admin')
            ->assertOk();
    }

    #[Test]
    public function a_format_fills_the_dimensions_and_another_size_stays_possible(): void
    {
        $this->actingAs(User::factory()->create());

        Livewire::test(CreateDisplay::class)
            ->assertFormSet(['format' => '64x32', 'width' => 64, 'height' => 32])
            ->fillForm(['name' => 'Vitrine', 'identifier' => 'vitrine', 'format' => '128x32'])
            ->assertFormSet(['width' => 128, 'height' => 32])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertDatabaseHas('displays', ['identifier' => 'vitrine', 'width' => 128, 'height' => 32]);

        $odd = Display::factory()->create(['width' => 96, 'height' => 48]);

        Livewire::test(EditDisplay::class, ['record' => $odd->getRouteKey()])
            ->assertFormSet(['format' => 'custom', 'width' => 96, 'height' => 48])
            ->fillForm(['width' => 300])
            ->call('save')
            ->assertHasFormErrors(['width' => 'max']);
    }

    #[Test]
    public function the_list_shows_and_filters_the_connection_status(): void
    {
        $online = Display::factory()->create(['name' => 'Hall', 'last_seen_at' => now()]);
        $offline = Display::factory()->create(['name' => 'Cuisine', 'last_seen_at' => null]);
        $disabled = Display::factory()->create(['name' => 'Archive', 'enabled' => false]);

        $this->actingAs(User::factory()->create());

        Livewire::test(ListDisplays::class)
            ->assertSee(['En ligne', 'Hors ligne', 'Désactivé'])
            ->filterTable('status', 'offline')
            ->assertCanSeeTableRecords([$offline])
            ->assertCanNotSeeTableRecords([$online, $disabled])
            ->filterTable('status', 'online')
            ->assertCanSeeTableRecords([$online])
            ->assertCanNotSeeTableRecords([$offline, $disabled]);
    }

    #[Test]
    public function authenticated_user_can_list_displays(): void
    {
        $user = User::factory()->create();
        Display::factory()->for($user)->create(['name' => 'Panneau hall']);

        $this->actingAs($user);

        Livewire::test(ListDisplays::class)
            ->assertSuccessful()
            ->assertCanSeeTableRecords(
                Display::query()->where('user_id', $user->id)->get(),
            );
    }

    #[Test]
    public function authenticated_user_can_create_a_display(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user);

        Livewire::test(CreateDisplay::class)
            ->fillForm([
                'name' => 'Panneau accueil',
                'identifier' => 'display-01',
                'width' => 64,
                'height' => 32,
                'enabled' => true,
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertDatabaseHas('displays', [
            'user_id' => $user->id,
            'name' => 'Panneau accueil',
            'identifier' => 'display-01',
            'width' => 64,
            'height' => 32,
            'enabled' => 1,
        ]);

        $display = Display::query()->where('identifier', 'display-01')->sole();
        $this->assertNotNull($display->token_hash);
        $this->assertSame($display->token_prefix.str_repeat('*', 34), $display->maskedToken());
        $this->assertSame(6, strlen($display->token_prefix));
    }

    #[Test]
    public function authenticated_user_can_update_a_display(): void
    {
        $user = User::factory()->create();
        $display = Display::factory()->for($user)->create();

        $this->actingAs($user);

        Livewire::test(EditDisplay::class, ['record' => $display->getRouteKey()])
            ->fillForm([
                'name' => 'Panneau renommé',
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertDatabaseHas('displays', [
            'id' => $display->id,
            'name' => 'Panneau renommé',
        ]);
    }

    #[Test]
    public function the_brightness_and_the_night_window_can_be_set(): void
    {
        $user = User::factory()->create();
        $display = Display::factory()->for($user)->create();

        $this->actingAs($user);

        Livewire::test(EditDisplay::class, ['record' => $display->getRouteKey()])
            ->fillForm([
                'brightness' => 70,
                'night_mode_enabled' => true,
                'night_starts_at' => '22:00',
                'night_ends_at' => '07:30',
                'night_brightness' => 10,
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertDatabaseHas('displays', [
            'id' => $display->id,
            'brightness' => 70,
            'night_mode_enabled' => 1,
            'night_starts_at' => '22:00',
            'night_ends_at' => '07:30',
            'night_brightness' => 10,
        ]);
    }

    #[Test]
    public function the_night_window_is_required_with_the_night_mode_and_the_brightness_is_bounded(): void
    {
        $user = User::factory()->create();
        $display = Display::factory()->for($user)->create();

        $this->actingAs($user);

        Livewire::test(EditDisplay::class, ['record' => $display->getRouteKey()])
            ->fillForm([
                'brightness' => 101,
                'night_mode_enabled' => true,
                'night_starts_at' => null,
                'night_ends_at' => null,
            ])
            ->call('save')
            ->assertHasFormErrors(['brightness', 'night_starts_at', 'night_ends_at']);
    }

    #[Test]
    public function authenticated_user_can_view_a_display(): void
    {
        $user = User::factory()->create();
        $display = Display::factory()->for($user)->create();

        $this->actingAs($user);

        Livewire::test(ViewDisplay::class, ['record' => $display->getRouteKey()])
            ->assertSuccessful();
    }

    #[Test]
    public function authenticated_user_can_delete_a_display(): void
    {
        $user = User::factory()->create();
        $display = Display::factory()->for($user)->create();

        $this->actingAs($user);

        Livewire::test(EditDisplay::class, ['record' => $display->getRouteKey()])
            ->callAction(DeleteAction::class);

        $this->assertDatabaseMissing('displays', ['id' => $display->id]);
    }

    #[Test]
    public function every_user_sees_the_displays_created_by_others_in_the_table(): void
    {
        $creator = User::factory()->create();
        $other = User::factory()->create();
        $display = Display::factory()->for($creator)->create(['name' => 'Display de l’agence']);

        $this->actingAs($other);

        Livewire::test(ListDisplays::class)
            ->assertCanSeeTableRecords([$display]);
    }

    #[Test]
    public function owner_can_generate_a_display_token_that_stays_hidden_on_the_view(): void
    {
        $user = User::factory()->create();
        $display = Display::factory()->for($user)->create(['name' => 'Panneau hall']);
        $plainText = 'display-token-plain-value-0123456789abcd';

        $this->actingAs($user);
        Str::createRandomStringsUsing(fn (): string => $plainText);

        try {
            Livewire::test(EditDisplay::class, ['record' => $display->getRouteKey()])
                ->callAction(TestAction::make('generateDisplayToken')->schemaComponent('token_actions'))
                ->assertDispatched('token-generated', title: 'Clé de « Panneau hall »', token: $plainText);
        } finally {
            Str::createRandomStringsNormally();
        }

        $display->refresh();

        $this->assertTrue($display->verifyToken($plainText));
        $this->assertNotSame($plainText, $display->token_hash);

        Livewire::test(ViewDisplay::class, ['record' => $display->getRouteKey()])
            ->assertSee(substr($plainText, 0, 6).str_repeat('*', 34))
            ->assertDontSee($plainText)
            ->assertDontSee($display->token_hash);
    }
}
