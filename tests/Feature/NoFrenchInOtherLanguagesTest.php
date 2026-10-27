<?php

namespace Tests\Feature;

use App\Models\Alert;
use App\Models\Content;
use App\Models\Display;
use App\Models\Playlist;
use App\Models\User;
use App\Support\Modules\ContentModuleSync;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * A page opened in another language does not keep a sentence of the French source: every text of the admin goes
 * through a translation, so a French one left on a page was missed.
 */
class NoFrenchInOtherLanguagesTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, array{string}>
     */
    public static function languages(): array
    {
        return ['English' => ['en'], 'Spanish' => ['es'], 'German' => ['de'], 'Italian' => ['it']];
    }

    #[Test]
    #[DataProvider('languages')]
    public function the_admin_pages_show_no_text_left_in_french(string $locale): void
    {
        $admin = User::factory()->admin()->create(['locale' => $locale]);
        $display = Display::factory()->create(['name' => 'Lobby', 'locale' => $locale]);
        $content = app(ContentModuleSync::class)->sync(Content::factory()->create(['name' => 'Welcome']), 'text', ['message' => 'HELLO']);
        $playlist = Playlist::factory()->create(['name' => 'Morning']);
        Alert::factory()->create(['title' => 'Fire drill']);

        $translations = json_decode((string) file_get_contents(base_path("lang/{$locale}.json")), true, flags: JSON_THROW_ON_ERROR);
        $sentences = array_filter(
            array_keys($translations),
            fn (string $french): bool => str_contains($french, ' ')
                && mb_strlen($french) >= 12
                && $translations[$french] !== $french
                && ! str_contains($french, ':'),
        );

        $leftovers = [];

        foreach ([
            '/admin', '/admin/displays', '/admin/displays/create', "/admin/displays/{$display->id}", "/admin/displays/{$display->id}/edit",
            '/admin/contents', '/admin/contents/create', "/admin/contents/{$content->id}", "/admin/contents/{$content->id}/edit",
            '/admin/playlists', "/admin/playlists/{$playlist->id}", "/admin/playlists/{$playlist->id}/edit",
            '/admin/alerts', '/admin/compositions', '/admin/pixel-arts', '/admin/pixel-arts/create', '/admin/orders',
            '/admin/display-histories', '/admin/display-events', '/admin/users', '/admin/users/create', '/admin/authorized-senders',
            '/admin/authorized-senders/create', '/admin/configuration', '/admin/audit-logs', '/admin/profile',
        ] as $url) {
            $response = $this->actingAs($admin)->get($url);
            $this->assertSame(200, $response->getStatusCode(), $url.' -> '.$response->headers->get('Location'));
            $page = html_entity_decode((string) $response->getContent(), ENT_QUOTES);

            foreach ($sentences as $french) {
                if (str_contains($page, $french)) {
                    $leftovers[$url][] = $french;
                }
            }
        }

        $this->assertSame([], $leftovers, "French texts left on pages in {$locale}");
    }
}
