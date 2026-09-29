<?php

namespace App\Support\Preview;

use Illuminate\Support\Str;

/**
 * Fixed 5×7 glyphs used to rasterize text on the LED matrix.
 *
 * The shape of glyph "1" (row 0 is 00100) and glyph "2" (row 0 is 01110)
 * is part of the preview contract.
 */
final class BitmapFont
{
    public const Width = 5;

    public const Height = 7;

    public const Advance = 6;

    /**
     * @var array<string, list<string>>
     */
    private const GLYPHS = [
        ' ' => [
            '00000',
            '00000',
            '00000',
            '00000',
            '00000',
            '00000',
            '00000',
        ],
        '0' => [
            '01110',
            '10001',
            '10011',
            '10101',
            '11001',
            '10001',
            '01110',
        ],
        '1' => [
            '00100',
            '01100',
            '00100',
            '00100',
            '00100',
            '00100',
            '01110',
        ],
        '2' => [
            '01110',
            '10001',
            '00001',
            '00010',
            '00100',
            '01000',
            '11111',
        ],
        '3' => [
            '11110',
            '00001',
            '00001',
            '01110',
            '00001',
            '00001',
            '11110',
        ],
        '4' => [
            '00010',
            '00110',
            '01010',
            '10010',
            '11111',
            '00010',
            '00010',
        ],
        '5' => [
            '11111',
            '10000',
            '11110',
            '00001',
            '00001',
            '10001',
            '01110',
        ],
        '6' => [
            '01110',
            '10000',
            '11110',
            '10001',
            '10001',
            '10001',
            '01110',
        ],
        '7' => [
            '11111',
            '00001',
            '00010',
            '00100',
            '01000',
            '01000',
            '01000',
        ],
        '8' => [
            '01110',
            '10001',
            '10001',
            '01110',
            '10001',
            '10001',
            '01110',
        ],
        '9' => [
            '01110',
            '10001',
            '10001',
            '01111',
            '00001',
            '00001',
            '01110',
        ],
        ':' => [
            '00000',
            '00100',
            '00100',
            '00000',
            '00100',
            '00100',
            '00000',
        ],
        '/' => [
            '00001',
            '00010',
            '00010',
            '00100',
            '01000',
            '01000',
            '10000',
        ],
    ];

    public function measure(string $text, int $scale = 1): int
    {
        if ($text === '') {
            return 0;
        }

        return Str::length($text) * self::Advance * max(1, $scale);
    }

    /**
     * @return list<string>
     */
    public function rows(string $character): array
    {
        return self::GLYPHS[$character] ?? self::GLYPHS[' '];
    }
}
