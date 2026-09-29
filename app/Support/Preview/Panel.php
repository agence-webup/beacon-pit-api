<?php

namespace App\Support\Preview;

/**
 * Matrix size used by module layouts and the panel preview.
 */
final class Panel
{
    public const Width = 64;

    public const Height = 32;

    /**
     * Height of one text line at scale 1, including one pixel of vertical padding.
     */
    public const LineBox = 8;

    public const LineGap = 2;
}
