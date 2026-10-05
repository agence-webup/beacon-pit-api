<?php

namespace Tests\Feature;

use App\Models\Display;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class DisplayTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function displays_table_is_created_by_migrations(): void
    {
        $this->assertTrue(
            Schema::hasTable('displays'),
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
    public function deleting_the_creator_keeps_the_display(): void
    {
        $user = User::factory()->create();
        $display = Display::factory()->for($user)->create();

        $user->delete();

        $this->assertDatabaseHas('displays', ['id' => $display->id, 'user_id' => null]);
    }

    #[Test]
    public function identifier_must_be_unique(): void
    {
        Display::factory()->create(['identifier' => 'display-01']);

        $this->expectException(QueryException::class);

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

    #[Test]
    public function generated_token_is_stored_as_a_hash_and_verifies_once(): void
    {
        $display = Display::factory()->create();
        $plainText = 'display-token-plain-value-0123456789abcd';

        Str::createRandomStringsUsing(fn (): string => $plainText);

        try {
            $returned = $display->generateToken();
        } finally {
            Str::createRandomStringsNormally();
        }

        $display->refresh();

        $this->assertSame($plainText, $returned);
        $this->assertNotSame($plainText, $display->token_hash);
        $this->assertTrue($display->verifyToken($plainText));
        $this->assertFalse($display->verifyToken('other-token'));
        $this->assertDatabaseMissing('displays', [
            'id' => $display->id,
            'token_hash' => $plainText,
        ]);
        $this->assertArrayNotHasKey('token_hash', $display->toArray());
    }

    #[Test]
    public function regenerating_a_token_rejects_the_previous_secret(): void
    {
        $display = Display::factory()->create();
        $secrets = ['first-display-token-0123456789abcdef', 'second-display-token-0123456789abcde'];
        $index = 0;

        Str::createRandomStringsUsing(function () use (&$index, $secrets): string {
            $secret = $secrets[$index];
            $index++;

            return $secret;
        });

        try {
            $first = $display->generateToken();
            $second = $display->generateToken();
        } finally {
            Str::createRandomStringsNormally();
        }

        $display->refresh();

        $this->assertFalse($display->verifyToken($first));
        $this->assertTrue($display->verifyToken($second));
    }

    #[Test]
    public function display_without_a_token_rejects_every_secret(): void
    {
        $display = Display::factory()->create();

        $this->assertFalse($display->verifyToken('display-token'));
        $this->assertFalse($display->verifyToken(''));
    }

    #[Test]
    public function token_hash_cannot_be_mass_assigned(): void
    {
        $display = Display::factory()->create();

        $display->update([
            'token_hash' => hash('sha256', 'chosen-secret'),
        ]);

        $display->refresh();

        $this->assertNull($display->token_hash);
        $this->assertFalse($display->verifyToken('chosen-secret'));
    }
}
