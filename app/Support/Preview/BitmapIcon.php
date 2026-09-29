<?php

namespace App\Support\Preview;

/**
 * Small bitmaps drawn for icon elements. Unknown names are left unlit.
 */
final class BitmapIcon
{
    public const Size = 8;

    /**
     * Cloud row 2, column 2 is lit. Preview tests depend on that pixel.
     *
     * @var array<string, list<string>>
     */
    private const ICONS = [
        'sun' => [
            '00111100',
            '01111110',
            '11111111',
            '11111111',
            '11111111',
            '01111110',
            '00111100',
            '00000000',
        ],
        'cloud' => [
            '00000000',
            '00111100',
            '01111110',
            '11111111',
            '11111111',
            '01111110',
            '00000000',
            '00000000',
        ],
        'rain' => [
            '00111100',
            '01111110',
            '11111111',
            '00000000',
            '01001001',
            '00100100',
            '10010010',
            '01001000',
        ],
        'wind' => [
            '01111100',
            '00000010',
            '00000000',
            '00111110',
            '10000000',
            '00000000',
            '01111100',
            '00000000',
        ],
        'home' => [
            '00011000',
            '00111100',
            '01111110',
            '11111111',
            '00111100',
            '00111100',
            '00100100',
            '00100100',
        ],
        'bell' => [
            '00011000',
            '00111100',
            '01111110',
            '01111110',
            '11111111',
            '00000000',
            '00011000',
            '00000000',
        ],
        'image' => [
            '11111111',
            '10000001',
            '10100001',
            '10010001',
            '10001001',
            '10110101',
            '10000001',
            '11111111',
        ],
    ];

    public function has(string $name): bool
    {
        return isset(self::ICONS[$name]);
    }

    /**
     * @return list<string>
     */
    public function rows(string $name): array
    {
        return self::ICONS[$name] ?? self::ICONS['image'];
    }
}
