<?php

namespace Tests\Feature;

use App\Models\Alert;
use App\Models\AuthorizedSender;
use App\Models\Content;
use App\Models\Display;
use App\Models\DisplayFrame;
use App\Models\DisplayHistory;
use App\Support\AlertLevel;
use App\Support\Display\DisplayAlertOverlay;
use App\Support\Display\DisplayBroadcaster;
use App\Support\Modules\ContentModuleSync;
use App\Support\Preview\ModulePreview;
use App\Support\SenderAbility;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class AlertLevelsTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, array{string, string}>
     */
    public static function levels(): array
    {
        return [
            'info is blue' => ['info', '#00B4FF'],
            'warning is orange' => ['warning', '#FFA500'],
            'critical is red' => ['critical', '#FF0000'],
        ];
    }

    #[Test]
    #[DataProvider('levels')]
    public function the_module_draws_the_alert_in_the_color_of_its_level(string $level, string $color): void
    {
        $buffer = app(ModulePreview::class)->render('alert', ['message' => 'TEST', 'level' => $level]);

        $this->assertSame($color, $buffer->get(0, 0), 'the bar');
        $this->assertSame([$color], array_values(array_unique(array_column($buffer->litPixels(), 2))));
        $this->assertSame($color, AlertLevel::panelColor($level));
    }

    #[Test]
    #[DataProvider('levels')]
    public function an_alert_from_a_sender_is_drawn_in_the_color_of_its_level(string $level, string $color): void
    {
        $display = Display::factory()->create();
        Alert::factory()->create(['level' => $level, 'title' => 'TEST']);

        app(DisplayAlertOverlay::class)->tick();

        $pixels = DisplayFrame::query()->where('display_id', $display->id)->sole()->payload['pixels'];
        $this->assertSame([$color], array_values(array_unique(array_column($pixels, 2))));
    }

    #[Test]
    public function only_a_critical_alert_blinks_unless_the_sender_chooses(): void
    {
        $this->assertSame('blink', Alert::factory()->make(['level' => 'critical', 'behavior' => null])->effectiveBehavior());
        $this->assertSame('static', Alert::factory()->make(['level' => 'warning', 'behavior' => null])->effectiveBehavior());
        $this->assertSame('static', Alert::factory()->make(['level' => 'info', 'behavior' => null])->effectiveBehavior());
        $this->assertSame('static', Alert::factory()->make(['level' => 'critical', 'behavior' => 'static'])->effectiveBehavior());
        $this->assertSame('blink', Alert::factory()->make(['level' => 'info', 'behavior' => 'blink'])->effectiveBehavior());
    }

    #[Test]
    public function a_blinking_alert_asks_the_node_to_blink(): void
    {
        $display = Display::factory()->create();
        Alert::factory()->create(['level' => 'critical', 'title' => 'URGENT']);

        app(DisplayAlertOverlay::class)->tick();

        $payload = DisplayFrame::query()->where('display_id', $display->id)->sole()->payload;
        $this->assertSame(['on_ms' => 600, 'off_ms' => 400], $payload['blink']);
        $this->assertSame(['on_ms' => 600, 'off_ms' => 400], DisplayHistory::query()->sole()->blink);
    }

    #[Test]
    public function a_steady_alert_does_not_blink(): void
    {
        $display = Display::factory()->create();
        Alert::factory()->create(['level' => 'warning', 'title' => 'NOTE']);

        app(DisplayAlertOverlay::class)->tick();

        $this->assertArrayNotHasKey('blink', DisplayFrame::query()->where('display_id', $display->id)->sole()->payload);
    }

    #[Test]
    public function the_api_accepts_a_behavior_and_validates_it(): void
    {
        $token = AuthorizedSender::factory()->allowing([SenderAbility::Alerts])->create()->generateToken();

        $this->withToken($token)->postJson('/api/alerts', ['level' => 'info', 'title' => 'A', 'behavior' => 'blink'])->assertCreated();
        $this->withToken($token)->postJson('/api/alerts', ['level' => 'critical', 'title' => 'B'])->assertCreated();
        $this->withToken($token)->postJson('/api/alerts', ['level' => 'info', 'title' => 'C', 'behavior' => 'flash'])->assertUnprocessable();

        $this->assertSame(['blink', null], Alert::query()->orderBy('id')->pluck('behavior')->all());
    }

    #[Test]
    public function a_module_content_blinks_when_its_behavior_says_so(): void
    {
        $display = Display::factory()->create();
        $blinking = app(ContentModuleSync::class)->sync(Content::factory()->create(['enabled' => true]), 'alert', ['message' => 'STOP', 'level' => 'critical', 'behavior' => 'blink']);
        $steady = app(ContentModuleSync::class)->sync(Content::factory()->create(['enabled' => true]), 'alert', ['message' => 'STOP', 'level' => 'info', 'behavior' => 'static']);
        $broadcaster = app(DisplayBroadcaster::class);

        $this->assertSame(['on_ms' => 600, 'off_ms' => 400], $broadcaster->show($display, $blinking->fresh())['blink']);
        $this->assertArrayNotHasKey('blink', $broadcaster->show($display, $steady->fresh()));
    }

    #[Test]
    public function a_replayed_alert_blinks_like_the_original(): void
    {
        $display = Display::factory()->create();
        $content = app(ContentModuleSync::class)->sync(Content::factory()->create(['enabled' => true]), 'alert', ['message' => 'STOP', 'level' => 'critical', 'behavior' => 'blink']);
        $broadcaster = app(DisplayBroadcaster::class);
        $broadcaster->show($display, $content->fresh());

        $payload = $broadcaster->replay($display, DisplayHistory::query()->sole());

        $this->assertSame('ALERT', $payload['mode']);
        $this->assertSame(['on_ms' => 600, 'off_ms' => 400], $payload['blink']);
        $this->assertArrayNotHasKey('transition', $payload);
    }
}
