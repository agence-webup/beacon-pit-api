<?php

namespace Tests\Feature;

use App\Filament\Pages\Auth\EditProfile;
use App\Filament\Resources\Displays\Pages\ViewDisplay;
use App\Models\Display;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * The language of a user (admin, e-mails) and of a display (texts on the panel).
 */
class UserLocaleTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function the_admin_speaks_the_language_of_the_signed_in_user(): void
    {
        $user = User::factory()->admin()->create(['locale' => 'en']);

        $this->actingAs($user)->get('/admin');

        $this->assertSame('en', app()->getLocale());
    }

    #[Test]
    public function the_admin_stays_in_the_default_language_until_the_user_chooses_one(): void
    {
        $user = User::factory()->admin()->create(['locale' => null]);

        $this->actingAs($user)->get('/admin');

        $this->assertSame('fr', app()->getLocale());
    }

    #[Test]
    public function a_language_that_is_no_longer_offered_falls_back_to_the_default(): void
    {
        $user = User::factory()->admin()->create(['locale' => 'nl']);

        $this->actingAs($user)->get('/admin');

        $this->assertSame('fr', app()->getLocale());
    }

    #[Test]
    public function the_login_page_is_in_the_default_language(): void
    {
        $this->get('/admin/login');

        $this->assertSame('fr', app()->getLocale());
    }

    #[Test]
    public function the_user_preferred_locale_is_the_one_mails_and_notifications_use(): void
    {
        $this->assertSame('es', User::factory()->make(['locale' => 'es'])->preferredLocale());
        $this->assertSame('fr', User::factory()->make(['locale' => null])->preferredLocale());
    }

    #[Test]
    public function a_display_draws_its_texts_in_its_own_language(): void
    {
        $this->assertSame('it', Display::factory()->make(['locale' => 'it'])->effectiveLocale());
        $this->assertSame('fr', Display::factory()->make(['locale' => null])->effectiveLocale());
    }

    #[Test]
    public function the_profile_saves_the_language_the_user_chooses(): void
    {
        $user = User::factory()->create(['locale' => null]);
        $this->actingAs($user);

        Livewire::test(EditProfile::class)
            ->fillForm(['locale' => 'de'])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame('de', $user->fresh()->locale);
    }

    #[Test]
    public function the_profile_shows_the_default_language_to_a_user_who_never_chose_one(): void
    {
        $this->actingAs(User::factory()->create(['locale' => null]));

        Livewire::test(EditProfile::class)->assertFormSet(['locale' => 'fr']);
    }

    #[Test]
    public function the_profile_rejects_a_language_that_is_not_offered(): void
    {
        $user = User::factory()->create(['locale' => 'en']);
        $this->actingAs($user);

        Livewire::test(EditProfile::class)
            ->fillForm(['locale' => 'nl'])
            ->call('save')
            ->assertHasFormErrors(['locale']);

        $this->assertSame('en', $user->fresh()->locale);
    }

    #[Test]
    public function the_menu_switches_the_language_and_returns_to_the_page(): void
    {
        $user = User::factory()->create(['locale' => 'fr']);

        $this->actingAs($user)
            ->from('/admin/displays')
            ->post('/admin/locale/es')
            ->assertRedirect('/admin/displays');

        $this->assertSame('es', $user->fresh()->locale);
    }

    #[Test]
    public function the_menu_refuses_a_language_that_is_not_offered(): void
    {
        $user = User::factory()->create(['locale' => 'fr']);

        $this->actingAs($user)->post('/admin/locale/nl')->assertNotFound();

        $this->assertSame('fr', $user->fresh()->locale);
    }

    #[Test]
    public function a_guest_cannot_switch_the_language(): void
    {
        $this->post('/admin/locale/en')->assertRedirect(route('filament.admin.auth.login'));
    }

    #[Test]
    public function the_user_menu_offers_every_language_but_the_current_one(): void
    {
        $user = User::factory()->admin()->create(['locale' => 'fr']);

        $this->actingAs($user)->get('/admin')
            ->assertSee(route('filament.admin.locale', 'en'), false)
            ->assertSee(route('filament.admin.locale', 'de'), false)
            ->assertDontSee(route('filament.admin.locale', 'fr'), false);
    }

    #[Test]
    public function the_display_page_names_the_language_of_its_texts(): void
    {
        $this->actingAs(User::factory()->admin()->create(['locale' => 'en']));
        $display = Display::factory()->create(['locale' => 'de']);

        Livewire::test(ViewDisplay::class, ['record' => $display->getRouteKey()])->assertSee('Deutsch');
    }
}
