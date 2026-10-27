<?php

namespace Tests\Unit\Preview;

use App\Models\ContentElement;
use App\Support\ContentElementType;
use App\Support\Modules\PanelWrappedText;
use App\Support\Preview\BitmapFont;
use App\Support\Preview\PanelPreview;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class BitmapFontTest extends TestCase
{
    #[Test]
    public function text_keeps_the_case_it_was_typed_in(): void
    {
        $font = new BitmapFont;

        $this->assertSame('Bonjour Le Monde', $font->normalize('Bonjour Le Monde'));
        $this->assertSame('Cafe Creme', $font->normalize('Café Crème'));
        $this->assertSame('12°C 5€', $font->normalize('12°C 5€'));
    }

    #[Test]
    public function every_letter_has_a_distinct_glyph_in_both_cases(): void
    {
        $font = new BitmapFont;
        $blank = $font->rows(' ');

        foreach (range('a', 'z') as $lower) {
            $upper = strtoupper($lower);

            $this->assertNotSame($blank, $font->rows($lower), "Missing glyph {$lower}");
            $this->assertNotSame($blank, $font->rows($upper), "Missing glyph {$upper}");
            $this->assertNotSame($font->rows($upper), $font->rows($lower), "{$lower} looks like {$upper}");

            $rows = $font->rows($lower);
            $this->assertCount(BitmapFont::Height, $rows);

            foreach ($rows as $row) {
                $this->assertMatchesRegularExpression('/^[01]{'.BitmapFont::Width.'}$/', $row);
            }
        }
    }

    #[Test]
    public function the_punctuation_of_an_alert_title_has_its_own_glyph(): void
    {
        $font = new BitmapFont;
        $blank = $font->rows(' ');
        $seen = [];

        foreach (['!', '?', ',', "'", '(', ')'] as $mark) {
            $rows = $font->rows($mark);

            $this->assertNotSame($blank, $rows, "Missing glyph {$mark}");
            $this->assertNotContains($rows, $seen, "{$mark} looks like another mark");
            $this->assertCount(BitmapFont::Height, $rows);

            foreach ($rows as $row) {
                $this->assertMatchesRegularExpression('/^[01]{'.BitmapFont::Width.'}$/', $row);
            }

            $seen[] = $rows;
        }

        $this->assertSame($font->rows("'"), $font->rows($font->normalize('’')));
    }

    #[Test]
    public function the_signs_of_everyday_texts_have_their_own_glyph(): void
    {
        $font = new BitmapFont;
        $blank = $font->rows(' ');
        $seen = [];

        foreach (['"', '_', ';', '<', '>', '&', '@', '#', '*', '=', '[', ']'] as $sign) {
            $rows = $font->rows($sign);

            $this->assertNotSame($blank, $rows, "Missing glyph {$sign}");
            $this->assertNotContains($rows, $seen, "{$sign} looks like another sign");
            $this->assertCount(BitmapFont::Height, $rows);

            foreach ($rows as $row) {
                $this->assertMatchesRegularExpression('/^[01]{'.BitmapFont::Width.'}$/', $row);
            }

            $seen[] = $rows;
        }
    }

    #[Test]
    public function french_quotation_marks_are_drawn(): void
    {
        $font = new BitmapFont;

        $this->assertSame('<< Incendie ! >>', $font->normalize('« Incendie ! »'));
        $this->assertSame([], $font->undrawable('« Incendie ! »'));
    }

    #[Test]
    public function it_lists_once_each_character_that_would_be_a_blank(): void
    {
        $font = new BitmapFont;

        $this->assertSame(['{', '}', '|'], $font->undrawable("Café {a} {b} |\n"));
    }

    #[Test]
    public function a_letter_with_an_accent_is_drawn_so_it_is_not_reported(): void
    {
        $this->assertSame([], (new BitmapFont)->undrawable('Été à Noël, ça va ? ñ ü ß'));
    }

    #[Test]
    public function lowercase_letters_share_the_baseline_of_the_capitals(): void
    {
        $font = new BitmapFont;

        foreach (['a', 'c', 'e', 'o', 's', 'u', 'z', 'n', 'm'] as $lower) {
            $this->assertNotSame('00000', $font->rows($lower)[6], "{$lower} must touch the baseline");
        }
    }

    #[Test]
    public function wrapped_text_keeps_its_case(): void
    {
        $lines = (new PanelWrappedText)->lines('Bonjour', 'VIDE');

        $this->assertSame(['Bonjour'], $lines);
    }

    #[Test]
    public function preview_draws_a_lowercase_letter_with_its_own_shape(): void
    {
        $draw = fn (string $text) => app(PanelPreview::class)->render([
            new ContentElement([
                'element_type' => ContentElementType::Text,
                'position_x' => 0,
                'position_y' => 0,
                'width' => 8,
                'height' => 8,
                'data' => ['text' => $text, 'size' => 8, 'align' => 'left', 'color' => '#FFFFFF'],
            ]),
        ]);

        $upper = $draw('A');
        $lower = $draw('a');

        $this->assertSame('#FFFFFF', $upper->get(1, 0));
        $this->assertNull($lower->get(1, 0));
        $this->assertSame('#FFFFFF', $lower->get(1, 2));
    }
}
