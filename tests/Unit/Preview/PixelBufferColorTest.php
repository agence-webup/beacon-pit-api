<?php

namespace Tests\Unit\Preview;

use App\Support\ContentType;
use App\Support\Modules\ModuleRegistry;
use App\Support\Preview\ModulePreview;
use App\Support\Preview\PixelBuffer;
use Illuminate\Support\Facades\Validator;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class PixelBufferColorTest extends TestCase
{
    #[Test]
    public function an_opaque_color_is_kept_and_normalised(): void
    {
        $buffer = new PixelBuffer;
        $buffer->set(0, 0, '#11ff11');
        $buffer->set(1, 0, '11FF11');
        $buffer->set(2, 0, '#11FF11FF');

        $this->assertSame('#11FF11', $buffer->get(0, 0));
        $this->assertSame('#11FF11', $buffer->get(1, 0));
        $this->assertSame('#11FF11', $buffer->get(2, 0));
    }

    #[Test]
    public function the_alpha_dims_the_color_like_the_node_does(): void
    {
        $buffer = new PixelBuffer;
        $buffer->set(0, 0, '#11FF1144');
        $buffer->set(1, 0, '#FF000080');
        $buffer->set(2, 0, '#FFFFFF00');

        $this->assertSame('#054405', $buffer->get(0, 0));
        $this->assertSame('#800000', $buffer->get(1, 0));
        $this->assertSame('#000000', $buffer->get(2, 0));
    }

    #[Test]
    public function an_invalid_color_is_ignored(): void
    {
        $buffer = new PixelBuffer;
        $buffer->set(0, 0, '#12345');
        $buffer->set(1, 0, '#1234567');
        $buffer->set(2, 0, 'green');

        $this->assertSame([], $buffer->litPixels());
    }

    #[Test]
    public function a_module_preview_with_an_alpha_color_is_not_black(): void
    {
        $buffer = app(ModulePreview::class)->render(ContentType::Datetime, ['color' => '#11FF1144']);

        $colors = array_unique(array_column($buffer->litPixels(), 2));

        $this->assertNotEmpty($colors);
        $this->assertSame(['#054405'], array_values($colors));
    }

    #[Test]
    public function every_module_accepts_a_color_with_alpha(): void
    {
        foreach (app(ModuleRegistry::class)->all() as $module) {
            if (! array_key_exists('color', $module->parameterValidationRules())) {
                continue;
            }

            $rules = ['color' => $module->parameterValidationRules()['color']];

            $this->assertTrue(Validator::make(['color' => '#11FF1144'], $rules)->passes(), $module->key());
            $this->assertTrue(Validator::make(['color' => '#11FF11'], $rules)->passes(), $module->key());
            $this->assertFalse(Validator::make(['color' => '#11FF114'], $rules)->passes(), $module->key());
        }
    }
}
