<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * The admin opens, in the language of the signed-in user, with its menu translated.
 */
class AdminLanguagesTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, array{string, string, string}>
     */
    public static function languagesAndTheirMenu(): array
    {
        return [
            'French' => ['fr', 'Panneaux', 'Diffusion'],
            'English' => ['en', 'Displays', 'Broadcast'],
            'Spanish' => ['es', 'Paneles', 'Difusión'],
            'German' => ['de', 'Displays', 'Übertragung'],
            'Italian' => ['it', 'Pannelli', 'Trasmissione'],
        ];
    }

    #[Test]
    #[DataProvider('languagesAndTheirMenu')]
    public function the_menu_is_in_the_language_of_the_user(string $locale, string $displaysEntry, string $broadcastGroup): void
    {
        $admin = User::factory()->admin()->create(['locale' => $locale]);

        $this->actingAs($admin)->get('/admin')->assertOk()->assertSee($displaysEntry)->assertSee('data-group-label="'.$broadcastGroup.'"', false);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function languages(): array
    {
        return ['French' => ['fr'], 'English' => ['en'], 'Spanish' => ['es'], 'German' => ['de'], 'Italian' => ['it']];
    }

    #[Test]
    #[DataProvider('languages')]
    public function every_admin_page_opens_in_every_language(string $locale): void
    {
        $admin = User::factory()->admin()->create(['locale' => $locale]);

        foreach (['/admin', '/admin/displays', '/admin/displays/create', '/admin/contents', '/admin/playlists', '/admin/alerts', '/admin/orders', '/admin/display-histories', '/admin/users', '/admin/authorized-senders', '/admin/configuration', '/admin/audit-logs', '/admin/profile'] as $url) {
            $this->actingAs($admin)->get($url)->assertOk();
        }
    }
}
