<?php

namespace Tests\Feature;

use App\Models\Alert;
use App\Models\Display;
use App\Models\DisplayHistory;
use App\Models\DisplaySnapshot;
use App\Support\Display\DisplayPayload;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class DisplayShownHistoryTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function a_resolved_alert_no_longer_stands_for_what_the_panel_shows(): void
    {
        $display = Display::factory()->create();
        $content = $this->entry($display, DisplayPayload::Display, 'a');
        $this->entry($display, DisplayPayload::Alert, 'b');

        $this->assertSame($content->id, $display->fresh()->shownHistory()?->id, 'No alert is active: the panel is back on its content.');

        $later = $this->entry($display, DisplayPayload::Display, 'c');
        $this->entry($display, DisplayPayload::Alert, 'd');

        $this->assertSame($later->id, $display->fresh()->shownHistory()?->id);
    }

    #[Test]
    public function a_resolved_alert_alone_leaves_the_panel_dark(): void
    {
        $display = Display::factory()->create();
        $this->entry($display, DisplayPayload::Alert, 'a');

        $this->assertNull($display->fresh()->shownHistory());
    }

    #[Test]
    public function an_active_alert_is_shown(): void
    {
        $display = Display::factory()->create();
        $this->entry($display, DisplayPayload::Display, 'a');
        $alertEntry = $this->entry($display, DisplayPayload::Alert, 'b');
        $display->forceFill(['alert_id' => Alert::factory()->create()->id])->save();

        $this->assertSame($alertEntry->id, $display->fresh()->shownHistory()?->id);
    }

    private function entry(Display $display, string $mode, string $hash): DisplayHistory
    {
        $snapshot = DisplaySnapshot::query()->firstOrCreate(['hash' => sha1($hash)], ['width' => 64, 'height' => 32, 'pixels' => []]);

        return DisplayHistory::query()->create([
            'display_id' => $display->id,
            'snapshot_id' => $snapshot->id,
            'content_name' => $hash,
            'source' => $mode === DisplayPayload::Alert ? 'alert' : 'manual',
            'mode' => $mode,
            'created_at' => now()->addSeconds(DisplayHistory::query()->count()),
        ]);
    }
}
