<?php

namespace Tests\Unit\Preview;

use App\Models\ContentElement;
use App\Support\ContentElementType;
use App\Support\Preview\Panel;
use App\Support\Preview\PanelPreview;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class PanelPreviewTest extends TestCase
{
    #[Test]
    public function preview_rasterizes_a_glyph_onto_the_panel_and_exports_that_pixel(): void
    {
        $preview = $this->preview()->render([
            $this->text([
                'text' => '1',
                'size' => 8,
                'align' => 'left',
                'color' => '#FFCC00',
            ]),
        ]);

        $this->assertSame(Panel::Width, $preview->width);
        $this->assertSame(Panel::Height, $preview->height);
        $this->assertSame('#FFCC00', $preview->get(2, 0));
        $this->assertNull($preview->get(0, 0));
        $this->assertStringContainsString('viewBox="0 0 64 32"', $preview->toSvg());
        $this->assertStringContainsString(
            '<rect x="2" y="0" width="1" height="1" fill="#FFCC00"/>',
            $preview->toSvg(),
        );
    }

    #[Test]
    public function preview_clips_glyphs_to_the_element_box(): void
    {
        $preview = $this->preview()->render([
            $this->text([
                'text' => '1',
                'size' => 8,
                'align' => 'left',
                'color' => '#FFFFFF',
            ], width: 1),
        ]);

        $this->assertNull($preview->get(2, 0));
        $this->assertNull($preview->get(0, 0));
    }

    #[Test]
    public function preview_uses_the_datetime_source_instead_of_static_text(): void
    {
        config(['app.display_timezone' => 'Europe/Paris']);

        $preview = $this->preview()->render([
            $this->text([
                'text' => '9',
                'source' => 'datetime.time',
                'format' => 'H:i',
                'size' => 8,
                'align' => 'left',
                'color' => '#FFFFFF',
            ]),
        ], Carbon::parse('2026-09-29 14:30:00', 'Europe/Paris'));

        $this->assertSame('#FFFFFF', $preview->get(2, 0));
        $this->assertNull($preview->get(1, 0));
    }

    #[Test]
    public function preview_formats_the_current_moment_when_no_instant_is_given(): void
    {
        config(['app.display_timezone' => 'Europe/Paris']);
        $this->travelTo(Carbon::parse('2026-09-29 14:30:00', 'Europe/Paris'));

        $preview = $this->preview()->render([
            $this->text([
                'source' => 'datetime.time',
                'format' => 'H:i',
                'size' => 8,
                'align' => 'left',
                'color' => '#FFFFFF',
            ]),
        ]);

        $this->assertSame('#FFFFFF', $preview->get(2, 0));
    }

    #[Test]
    public function preview_falls_back_to_static_text_for_an_unknown_source(): void
    {
        $preview = $this->preview()->render([
            $this->text([
                'text' => '1',
                'source' => 'weather.temperature',
                'size' => 8,
                'align' => 'left',
                'color' => '#FFFFFF',
            ]),
        ]);

        $this->assertSame('#FFFFFF', $preview->get(2, 0));
    }

    #[Test]
    public function preview_fills_a_rectangle_and_lets_a_later_element_cover_it(): void
    {
        $preview = $this->preview()->render([
            new ContentElement([
                'element_type' => ContentElementType::Rectangle,
                'position_x' => 0,
                'position_y' => 0,
                'width' => 4,
                'height' => 4,
                'data' => ['color' => '#00FF00', 'filled' => true],
            ]),
            $this->text([
                'text' => '1',
                'size' => 8,
                'align' => 'left',
                'color' => '#FF0000',
            ]),
        ]);

        $this->assertSame('#00FF00', $preview->get(0, 0));
        $this->assertSame('#FF0000', $preview->get(2, 0));
        $this->assertNull($preview->get(4, 0));
    }

    #[Test]
    public function preview_lights_a_single_pixel_element(): void
    {
        $preview = $this->preview()->render([
            new ContentElement([
                'element_type' => ContentElementType::Pixel,
                'position_x' => 10,
                'position_y' => 4,
                'width' => 1,
                'height' => 1,
                'color' => '#0000FF',
            ]),
        ]);

        $this->assertSame('#0000FF', $preview->get(10, 4));
        $this->assertNull($preview->get(11, 4));
    }

    private function preview(): PanelPreview
    {
        return app(PanelPreview::class);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function text(array $data, int $width = 8, int $height = 8): ContentElement
    {
        return new ContentElement([
            'element_type' => ContentElementType::Text,
            'position_x' => 0,
            'position_y' => 0,
            'width' => $width,
            'height' => $height,
            'data' => $data,
        ]);
    }
}
