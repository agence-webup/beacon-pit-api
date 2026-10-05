<?php

namespace Tests\Feature;

use App\Models\Alert;
use App\Models\AuthorizedSender;
use App\Models\Display;
use App\Models\DisplayFrame;
use App\Support\Display\DisplayAlertOverlay;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class AlertDisplayTargetingTest extends TestCase
{
    use RefreshDatabase;

    private string $token;

    private Display $a;

    private Display $b;

    private Display $c;

    protected function setUp(): void
    {
        parent::setUp();

        $this->token = AuthorizedSender::factory()->create()->generateToken();
        [$this->a, $this->b, $this->c] = [Display::factory()->create(), Display::factory()->create(), Display::factory()->create()];
    }

    private function raise(array $override = [])
    {
        return $this->withToken($this->token)->postJson('/api/alerts', array_merge([
            'external_id' => 'x', 'level' => 'critical', 'title' => 'ALERTE',
        ], $override));
    }

    /** @return list<int> */
    private function alerted(): array
    {
        app(DisplayAlertOverlay::class)->tick();

        return DisplayFrame::query()->orderBy('display_id')->pluck('display_id')->all();
    }

    /** @return array<string, array{mixed}> */
    public static function untargeted(): array
    {
        return ['absent' => [['x' => 1]], 'null' => [['displays' => null]], 'empty' => [['displays' => []]]];
    }

    #[Test]
    #[DataProvider('untargeted')]
    public function an_alert_without_displays_goes_to_every_display(array $extra): void
    {
        $this->raise($extra)->assertCreated();

        $this->assertTrue(Alert::query()->sole()->all_displays);
        $this->assertSame([$this->a->id, $this->b->id, $this->c->id], $this->alerted());
    }

    #[Test]
    public function an_alert_only_goes_to_the_displays_it_names(): void
    {
        $this->raise(['displays' => [$this->a->identifier, $this->c->identifier]])->assertCreated();

        $alert = Alert::query()->sole();
        $this->assertFalse($alert->all_displays);
        $this->assertSame([$this->a->id, $this->c->id], $this->alerted());
        $this->assertNull($this->b->fresh()->alert_id);
    }

    #[Test]
    public function each_display_shows_the_top_alert_aimed_at_it(): void
    {
        $this->raise(['external_id' => 'low', 'level' => 'info', 'title' => 'INFO'])->assertCreated();
        $this->raise(['external_id' => 'high', 'level' => 'critical', 'title' => 'CRIT', 'displays' => [$this->a->identifier]])->assertCreated();

        app(DisplayAlertOverlay::class)->tick();

        $this->assertSame('CRIT', DisplayFrame::query()->where('display_id', $this->a->id)->sole()->payload['name']);
        $this->assertSame('INFO', DisplayFrame::query()->where('display_id', $this->b->id)->sole()->payload['name']);
    }

    #[Test]
    public function raising_it_again_changes_its_targets_and_the_panels_that_lose_it_go_back_to_normal(): void
    {
        $this->raise(['displays' => [$this->a->identifier, $this->b->identifier]])->assertCreated();
        app(DisplayAlertOverlay::class)->tick();

        $this->raise(['displays' => [$this->a->identifier]])->assertOk();
        app(DisplayAlertOverlay::class)->tick();

        $this->assertNotNull($this->a->fresh()->alert_id);
        $this->assertNull($this->b->fresh()->alert_id);

        $this->raise()->assertOk();
        $this->assertTrue(Alert::query()->sole()->all_displays);
        $this->assertSame([], Alert::query()->sole()->displays->all());
    }

    #[Test]
    public function an_unknown_display_is_refused(): void
    {
        $this->raise(['displays' => [$this->a->identifier, 'nope']])->assertUnprocessable()->assertJsonValidationErrors('displays.1');
        $this->raise(['displays' => 'salon'])->assertUnprocessable();
        $this->assertSame(0, Alert::query()->count());
    }

    #[Test]
    public function deleting_the_targeted_display_never_widens_the_alert_to_the_others(): void
    {
        $this->raise(['displays' => [$this->a->identifier]])->assertCreated();

        $this->a->delete();

        $this->assertSame([], $this->alerted());
    }
}
