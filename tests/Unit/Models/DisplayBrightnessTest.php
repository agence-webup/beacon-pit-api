<?php

namespace Tests\Unit\Models;

use App\Models\Display;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class DisplayBrightnessTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config(['app.display_timezone' => 'Europe/Paris']);
    }

    #[Test]
    public function the_brightness_is_the_setting_when_the_night_mode_is_off(): void
    {
        $display = new Display(['brightness' => 60, 'night_mode_enabled' => false, 'night_starts_at' => '22:00', 'night_ends_at' => '07:00']);

        $this->assertSame(60, $display->effectiveBrightness($this->paris('2026-10-01 23:30')));
    }

    #[Test]
    public function a_window_crossing_midnight_uses_the_night_brightness_inside_it(): void
    {
        $display = $this->nightDisplay('22:00', '07:00');

        $this->assertSame(0, $display->effectiveBrightness($this->paris('2026-10-01 22:00')));
        $this->assertSame(0, $display->effectiveBrightness($this->paris('2026-10-02 03:15')));
        $this->assertSame(0, $display->effectiveBrightness($this->paris('2026-10-02 06:59')));
        $this->assertSame(80, $display->effectiveBrightness($this->paris('2026-10-02 07:00')));
        $this->assertSame(80, $display->effectiveBrightness($this->paris('2026-10-01 21:59')));
        $this->assertSame(80, $display->effectiveBrightness($this->paris('2026-10-01 12:00')));
    }

    #[Test]
    public function a_window_within_one_day_works_too(): void
    {
        $display = $this->nightDisplay('13:00', '15:30');

        $this->assertSame(0, $display->effectiveBrightness($this->paris('2026-10-01 13:00')));
        $this->assertSame(0, $display->effectiveBrightness($this->paris('2026-10-01 15:29')));
        $this->assertSame(80, $display->effectiveBrightness($this->paris('2026-10-01 15:30')));
        $this->assertSame(80, $display->effectiveBrightness($this->paris('2026-10-01 12:59')));
    }

    #[Test]
    public function the_window_follows_the_display_timezone_not_utc(): void
    {
        $display = $this->nightDisplay('22:00', '07:00');

        // 21:30 UTC is 23:30 in Paris (summer time).
        $this->assertSame(0, $display->effectiveBrightness(Carbon::parse('2026-07-01 21:30', 'UTC')));
        // 06:30 UTC is 08:30 in Paris.
        $this->assertSame(80, $display->effectiveBrightness(Carbon::parse('2026-07-01 06:30', 'UTC')));
    }

    #[Test]
    public function an_incomplete_or_empty_window_never_applies(): void
    {
        $this->assertSame(80, $this->nightDisplay(null, '07:00')->effectiveBrightness($this->paris('2026-10-01 23:00')));
        $this->assertSame(80, $this->nightDisplay('22:00', null)->effectiveBrightness($this->paris('2026-10-01 23:00')));
        $this->assertSame(80, $this->nightDisplay('22:00', '22:00')->effectiveBrightness($this->paris('2026-10-01 22:00')));
    }

    #[Test]
    public function the_night_brightness_can_dim_instead_of_switching_off(): void
    {
        $display = $this->nightDisplay('22:00', '07:00', nightBrightness: 15);

        $this->assertSame(15, $display->effectiveBrightness($this->paris('2026-10-02 01:00')));
    }

    #[Test]
    public function the_night_mode_has_a_readable_label(): void
    {
        $this->assertSame('22:00 → 07:00 (éteint)', $this->nightDisplay('22:00', '07:00')->nightModeLabel());
        $this->assertSame('22:00 → 07:00 (15 %)', $this->nightDisplay('22:00', '07:00', nightBrightness: 15)->nightModeLabel());
        $this->assertSame('Désactivé', (new Display(['night_mode_enabled' => false]))->nightModeLabel());
    }

    private function nightDisplay(?string $start, ?string $end, int $nightBrightness = 0): Display
    {
        return new Display([
            'brightness' => 80,
            'night_mode_enabled' => true,
            'night_starts_at' => $start,
            'night_ends_at' => $end,
            'night_brightness' => $nightBrightness,
        ]);
    }

    private function paris(string $time): Carbon
    {
        return Carbon::parse($time, 'Europe/Paris');
    }
}
