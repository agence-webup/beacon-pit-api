<?php

namespace Tests\Unit\Preview;

use App\Support\ContentType;
use App\Support\Preview\ModulePreview;
use App\Support\Preview\Panel;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ModulePreviewTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config(['app.display_timezone' => 'Europe/Paris']);
    }

    #[Test]
    public function preview_rasterizes_a_module_from_its_parameters(): void
    {
        $this->fakeOpenWeather();

        $preview = app(ModulePreview::class)->render(ContentType::Weather, []);

        $this->assertSame(Panel::Width, $preview->width);
        $this->assertSame(Panel::Height, $preview->height);
        $this->assertSame('#FFFFFF', $preview->get(14, 7));
        $this->assertSame('#FFFFFF', $preview->get(4, 14));
        $this->assertStringContainsString('viewBox="0 0 64 32"', app(ModulePreview::class)->svg(ContentType::Weather, []));
    }

    #[Test]
    public function preview_uses_the_same_clock_scene_as_the_panel(): void
    {
        $moment = Carbon::parse('2026-09-29 14:30:00', 'Europe/Paris');
        $preview = app(ModulePreview::class)->render(ContentType::Datetime, [
            'display' => 'time',
        ], $moment);

        $this->assertSame('#FFFFFF', $preview->get(6, 9));
        $this->assertNull($preview->get(6, 4));
        $this->assertNull($preview->get(3, 21));
    }
}
