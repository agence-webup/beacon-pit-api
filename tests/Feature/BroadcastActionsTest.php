<?php

namespace Tests\Feature;

use App\Filament\Resources\Contents\Pages\ListContents;
use App\Filament\Resources\Contents\Pages\ViewContent;
use App\Filament\Resources\Displays\Pages\ListDisplays;
use App\Filament\Resources\Displays\Pages\ViewDisplay;
use App\Models\Content;
use App\Models\Display;
use App\Models\DisplayFrame;
use App\Models\DisplayStream;
use App\Models\User;
use App\Support\Display\DisplayPayload;
use App\Support\Modules\ContentModuleSync;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class BroadcastActionsTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();
        $this->actingAs($this->user);
    }

    #[Test]
    public function a_content_is_shown_on_a_display_from_the_display_page_without_a_duration(): void
    {
        $display = Display::factory()->for($this->user)->create();
        $content = $this->content('BONJOUR');

        Livewire::test(ViewDisplay::class, ['record' => $display->getRouteKey()])
            ->callAction('showContent', ['content_id' => $content->id, 'duration' => null])
            ->assertHasNoActionErrors()
            ->assertNotified();

        $frame = DisplayFrame::query()->sole();
        $this->assertSame($display->id, $frame->display_id);
        $this->assertSame(DisplayPayload::InfiniteDuration, $frame->payload['duration']);
        $stream = DisplayStream::query()->sole();
        $this->assertSame($content->id, $stream->content_id);
        $this->assertNull($stream->expires_at);
    }

    #[Test]
    public function a_duration_makes_the_display_temporary(): void
    {
        $display = Display::factory()->for($this->user)->create();
        $content = $this->content('ALERTE');

        Livewire::test(ViewDisplay::class, ['record' => $display->getRouteKey()])
            ->callAction('showContent', ['content_id' => $content->id, 'duration' => 30])
            ->assertHasNoActionErrors();

        $this->assertSame(30, DisplayFrame::query()->sole()->payload['duration']);
        $this->assertNotNull(DisplayStream::query()->sole()->expires_at);
    }

    #[Test]
    public function a_content_can_be_shown_on_several_displays_from_the_content_page(): void
    {
        $first = Display::factory()->for($this->user)->create();
        $second = Display::factory()->for($this->user)->create();
        $content = $this->content('BONJOUR');

        Livewire::test(ViewContent::class, ['record' => $content->getRouteKey()])
            ->callAction('showOnDisplays', ['display_ids' => [$first->id, $second->id], 'duration' => null])
            ->assertHasNoActionErrors();

        $this->assertEqualsCanonicalizing(
            [$first->id, $second->id],
            DisplayFrame::query()->pluck('display_id')->all(),
        );
    }

    #[Test]
    public function a_display_created_by_another_user_can_be_targeted(): void
    {
        $shared = Display::factory()->create();
        $content = $this->content('BONJOUR');

        Livewire::test(ViewContent::class, ['record' => $content->getRouteKey()])
            ->callAction('showOnDisplays', ['display_ids' => [$shared->id], 'duration' => null])
            ->assertHasNoActionErrors();

        $this->assertSame($shared->id, DisplayFrame::query()->sole()->display_id);
    }

    #[Test]
    public function a_disabled_content_cannot_be_shown(): void
    {
        $display = Display::factory()->for($this->user)->create();
        $content = $this->content('BONJOUR');
        $content->update(['enabled' => false]);

        Livewire::test(ListContents::class)
            ->assertTableActionHidden('showOnDisplays', $content);
        Livewire::test(ViewDisplay::class, ['record' => $display->getRouteKey()])
            ->callAction('showContent', ['content_id' => $content->id, 'duration' => null]);

        $this->assertSame(0, DisplayFrame::query()->count());
    }

    #[Test]
    public function the_display_list_offers_the_broadcast_action(): void
    {
        $display = Display::factory()->for($this->user)->create();
        $content = $this->content('BONJOUR');

        Livewire::test(ListDisplays::class)
            ->callTableAction('showContent', $display, ['content_id' => $content->id, 'duration' => null])
            ->assertHasNoTableActionErrors();

        $this->assertSame(1, DisplayFrame::query()->count());
    }

    #[Test]
    public function the_display_can_be_blanked(): void
    {
        $display = Display::factory()->for($this->user)->create();
        $content = $this->content('BONJOUR');

        Livewire::test(ViewDisplay::class, ['record' => $display->getRouteKey()])
            ->callAction('showContent', ['content_id' => $content->id, 'duration' => null])
            ->callAction('stopDisplay');

        $this->assertSame(0, DisplayStream::query()->count());
        $this->assertSame('clear', DisplayFrame::query()->latest('id')->first()->payload['type']);
    }

    private function content(string $message): Content
    {
        $content = Content::factory()->create(['name' => "Texte {$message}", 'enabled' => true]);

        return app(ContentModuleSync::class)->sync($content, 'text', ['message' => $message]);
    }
}
