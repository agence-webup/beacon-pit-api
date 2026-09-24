<?php

namespace Tests\Feature;

use App\Models\Display;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class DisplayTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function displays_table_is_created_by_migrations(): void
    {
        $this->assertTrue(
            \Illuminate\Support\Facades\Schema::hasTable('displays'),
        );
    }

    #[Test]
    public function a_display_belongs_to_a_user(): void
    {
        $user = User::factory()->create();
        $display = Display::factory()->for($user)->create();

        $this->assertTrue($display->user->is($user));
    }

    #[Test]
    public function a_user_can_own_multiple_displays(): void
    {
        $user = User::factory()->create();

        Display::factory()->count(2)->for($user)->create();

        $this->assertCount(2, $user->fresh()->displays);
    }

    #[Test]
    public function deleting_a_user_cascades_to_displays(): void
    {
        $user = User::factory()->create();
        $display = Display::factory()->for($user)->create();

        $user->delete();

        $this->assertDatabaseMissing('displays', ['id' => $display->id]);
    }

    #[Test]
    public function identifier_must_be_unique(): void
    {
        Display::factory()->create(['identifier' => 'display-01']);

        $this->expectException(\Illuminate\Database\QueryException::class);

        Display::factory()->create(['identifier' => 'display-01']);
    }

    #[Test]
    public function display_uses_default_dimensions_and_enabled_state(): void
    {
        $user = User::factory()->create();

        $display = Display::query()->create([
            'user_id' => $user->id,
            'name' => 'Panneau test',
            'identifier' => 'display-defaults',
        ]);

        $display->refresh();

        $this->assertSame(64, $display->width);
        $this->assertSame(32, $display->height);
        $this->assertTrue($display->enabled);
        $this->assertNull($display->token_hash);
    }

    #[Test]
    public function last_seen_label_shows_never_connected_when_null(): void
    {
        $display = Display::factory()->create(['last_seen_at' => null]);

        $this->assertSame('Jamais connecté', $display->lastSeenLabel());
    }
}
