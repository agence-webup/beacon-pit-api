<?php

namespace Tests\Feature;

use App\Models\Display;
use App\Models\DisplayFrame;
use App\Support\Display\DisplayBrightness;
use App\Support\Display\DisplayFrameQueue;
use App\Support\Display\DisplayPayload;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Found by the end-to-end run with the real Node client: a brightness change queued in the same tick as a content
 * refresh was deleted by the refresh, and only reached the panel at its next reconnection.
 */
class BrightnessQueueRaceTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function a_content_refresh_does_not_delete_a_brightness_waiting_for_the_panel(): void
    {
        $display = Display::factory()->create(['brightness' => 100]);
        $display->update(['brightness' => 40]);

        app(DisplayBrightness::class)->sync($display->fresh());
        app(DisplayFrameQueue::class)->push($display->id, DisplayPayload::clear(), replacePending: true);

        $pending = DisplayFrame::query()->where('display_id', $display->id)->where('status', DisplayFrame::Pending)->get();

        $this->assertTrue($pending->contains(fn (DisplayFrame $frame): bool => $frame->payload['type'] === 'brightness' && $frame->payload['brightness'] === 40), 'the brightness is still queued');
        $this->assertTrue($pending->contains(fn (DisplayFrame $frame): bool => $frame->payload['type'] === 'clear'));
    }

    #[Test]
    public function a_new_picture_still_replaces_the_picture_that_was_waiting(): void
    {
        $display = Display::factory()->create();
        $queue = app(DisplayFrameQueue::class);

        $queue->push($display->id, DisplayPayload::clear(), replacePending: true);
        $queue->push($display->id, DisplayPayload::clear(), replacePending: true);
        $queue->pushBrightness($display->id, 30);
        $queue->push($display->id, DisplayPayload::clear(), replacePending: true);

        $types = DisplayFrame::query()->where('display_id', $display->id)->where('status', DisplayFrame::Pending)->orderBy('id')->get()->map(fn (DisplayFrame $f): string => $f->payload['type'])->all();

        $this->assertSame(['brightness', 'clear'], $types, 'one waiting picture, and the brightness untouched');
    }

    #[Test]
    public function only_the_newest_brightness_is_kept(): void
    {
        $display = Display::factory()->create();
        $queue = app(DisplayFrameQueue::class);

        $queue->pushBrightness($display->id, 30);
        $queue->pushBrightness($display->id, 60);

        $frames = DisplayFrame::query()->where('display_id', $display->id)->where('status', DisplayFrame::Pending)->get();

        $this->assertCount(1, $frames);
        $this->assertSame(60, $frames->sole()->payload['brightness']);
    }

    #[Test]
    public function pending_frames_of_another_display_are_never_touched(): void
    {
        $mine = Display::factory()->create();
        $other = Display::factory()->create();
        $queue = app(DisplayFrameQueue::class);

        $queue->pushBrightness($other->id, 20);
        $queue->push($other->id, DisplayPayload::clear(), replacePending: true);
        $queue->push($mine->id, DisplayPayload::clear(), replacePending: true);

        $this->assertSame(2, DisplayFrame::query()->where('display_id', $other->id)->where('status', DisplayFrame::Pending)->count());
    }
}
