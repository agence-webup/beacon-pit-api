<?php

namespace Tests\Feature;

use App\Models\User;
use Filament\Facades\Filament;
use Filament\Pages\Page;
use Filament\Resources\Resource;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Walks every page the admin panel registers, as a guest, a deactivated account, a regular user and an administrator.
 *
 * The lists below are deliberate: a new resource or page that is in neither of them fails the sweep, which forces
 * a decision about who may open it instead of leaving it open by accident.
 */
class AdminAuthorizationSweepTest extends TestCase
{
    use RefreshDatabase;

    /** Resources and pages only an administrator may open. */
    private const AdminOnly = [
        'App\Filament\Resources\Users\UserResource',
        'App\Filament\Resources\AuthorizedSenders\AuthorizedSenderResource',
        'App\Filament\Resources\AuditLogs\AuditLogResource',
        'App\Filament\Pages\Configuration',
    ];

    /** Everything else is open to any active account. */
    private const EveryUser = [
        'App\Filament\Resources\Displays\DisplayResource',
        'App\Filament\Resources\Contents\ContentResource',
        'App\Filament\Resources\Playlists\PlaylistResource',
        'App\Filament\Resources\Compositions\CompositionResource',
        'App\Filament\Resources\PixelArts\PixelArtResource',
        'App\Filament\Resources\Alerts\AlertResource',
        'App\Filament\Resources\DisplayEvents\DisplayEventResource',
        'App\Filament\Resources\DisplayHistories\DisplayHistoryResource',
        'App\Filament\Resources\Orders\OrderResource',
        'App\Filament\Pages\Dashboard',
        'App\Filament\Pages\CompositionEditor',
    ];

    /**
     * @return array<string, string> Class => URL of its first page.
     */
    private function everyRegisteredPage(): array
    {
        $panel = Filament::getPanel('admin');
        $urls = [];

        foreach ($panel->getResources() as $resource) {
            /** @var class-string<resource> $resource */
            $urls[$resource] = $resource::getUrl('index', panel: 'admin');
        }

        foreach ($panel->getPages() as $page) {
            /** @var class-string<Page> $page */
            $urls[$page] = $page::getUrl(panel: 'admin');
        }

        return $urls;
    }

    #[Test]
    public function every_registered_page_has_a_decision(): void
    {
        $known = [...self::AdminOnly, ...self::EveryUser];
        $registered = array_keys($this->everyRegisteredPage());

        // Filament's own pages (profile, login…) are not in the lists: only the app's own classes are decided here.
        $unknown = array_values(array_filter(array_diff($registered, $known), fn (string $class): bool => str_starts_with($class, 'App\\')));

        $this->assertSame([], $unknown, 'A new resource or page needs a decision: add it to AdminOnly or EveryUser in this test (and give it a policy).');
        $this->assertSame([], array_values(array_diff($known, $registered)), 'This test lists a page that no longer exists.');
    }

    #[Test]
    public function a_guest_is_sent_to_the_login_page_from_every_page(): void
    {
        foreach ($this->everyRegisteredPage() as $class => $url) {
            $this->get($url)->assertRedirect(route('filament.admin.auth.login'), "{$class} must need a login");
        }
    }

    #[Test]
    public function a_deactivated_account_opens_nothing(): void
    {
        $this->actingAs(User::factory()->inactive()->admin()->create());

        foreach ($this->everyRegisteredPage() as $class => $url) {
            $status = $this->get($url)->getStatusCode();

            $this->assertContains($status, [302, 403], "{$class} opened for a deactivated administrator (HTTP {$status})");
        }
    }

    #[Test]
    public function a_regular_user_opens_exactly_the_everyday_pages(): void
    {
        $this->actingAs(User::factory()->create());

        foreach ($this->everyRegisteredPage() as $class => $url) {
            if (in_array($class, self::AdminOnly, true)) {
                $this->get($url)->assertForbidden("{$class} must be closed to a regular user");
            } elseif (in_array($class, self::EveryUser, true)) {
                $this->get($url)->assertOk("{$class} must open for a regular user");
            }
        }
    }

    #[Test]
    public function an_administrator_opens_every_page(): void
    {
        $this->actingAs(User::factory()->admin()->create());

        foreach ($this->everyRegisteredPage() as $class => $url) {
            $this->get($url)->assertOk("{$class} must open for an administrator");
        }
    }

    #[Test]
    public function the_create_pages_of_read_only_resources_do_not_exist(): void
    {
        $this->actingAs(User::factory()->admin()->create());

        foreach (['alerts', 'orders', 'display-events', 'display-histories', 'audit-logs'] as $slug) {
            $this->get("/admin/{$slug}/create")->assertNotFound();
        }
    }

    #[Test]
    public function an_administrator_who_loses_the_role_is_closed_out_on_the_next_request(): void
    {
        User::factory()->admin()->create(); // the last active administrator can never lose the role
        $user = User::factory()->admin()->create();
        $this->actingAs($user)->get('/admin/users')->assertOk();

        $user->forceFill(['is_admin' => false])->save();

        $this->get('/admin/users')->assertForbidden();
        $this->get('/admin/audit-logs')->assertForbidden();
        $this->get('/admin/configuration')->assertForbidden();
    }

    #[Test]
    public function an_account_deactivated_while_signed_in_is_closed_out_on_the_next_request(): void
    {
        User::factory()->admin()->create(); // the last active administrator can never be deactivated
        $user = User::factory()->admin()->create();
        $this->actingAs($user)->get('/admin/displays')->assertOk();

        $user->forceFill(['is_active' => false])->save();

        $this->assertContains($this->get('/admin/displays')->getStatusCode(), [302, 403]);
    }

    #[Test]
    public function a_record_page_of_an_admin_only_resource_is_closed_too(): void
    {
        $victim = User::factory()->create();
        $this->actingAs(User::factory()->create());

        $this->get("/admin/users/{$victim->id}/edit")->assertForbidden();
    }

    #[Test]
    public function the_health_check_and_the_login_page_stay_public_and_nothing_else_does(): void
    {
        $this->get('/up')->assertOk();
        $this->get('/admin/login')->assertOk();
        $this->get('/admin/password-reset/request')->assertOk();
        $this->get('/admin/register')->assertNotFound();
        $this->assertContains($this->get('/storage/display-images/x.png')->getStatusCode(), [403, 404], 'uploaded pictures are not served publicly');
    }
}
