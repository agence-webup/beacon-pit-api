<?php

namespace App\Support\Modules;

use App\Support\Preview\BitmapFont;
use App\Support\Preview\Panel;
use Illuminate\Support\Str;

/**
 * Breaks a message into the lines an alert and a welcome text can show.
 */
final class PanelWrappedText
{
    public const MaxLines = 4;

    public const CharactersPerLine = 10;

    public function __construct(private BitmapFont $font = new BitmapFont) {}

    /**
     * @return list<string>
     */
    public function lines(string $message, string $fallback): array
    {
        $message = $this->font->normalize($message);
        $paragraphs = preg_split("/\R/u", trim($message)) ?: [];
        $lines = [];

        foreach ($paragraphs as $paragraph) {
            array_push($lines, ...$this->wrapParagraph($paragraph));
        }

        if ($lines === []) {
            return [$fallback];
        }

        if (count($lines) <= self::MaxLines) {
            return $lines;
        }

        $flat = preg_replace('/\s+/u', ' ', trim($message)) ?? $message;

        return array_slice($this->hardWrap($flat), 0, self::MaxLines);
    }

    /**
     * @param  list<string>  $lines
     */
    public function scale(array $lines): int
    {
        return count($lines) === 1 && $this->font->measure($lines[0], 2) <= Panel::Width ? 2 : 1;
    }

    /**
     * @return list<string>
     */
    private function wrapParagraph(string $paragraph): array
    {
        $remaining = trim($paragraph);

        if ($remaining === '') {
            return [];
        }

        $lines = [];

        while ($remaining !== '') {
            if (Str::length($remaining) <= self::CharactersPerLine) {
                $lines[] = $remaining;

                break;
            }

            $window = Str::substr($remaining, 0, self::CharactersPerLine);
            $breakAt = mb_strrpos($window, ' ');

            if ($breakAt === false || $breakAt < 1) {
                $lines[] = $window;
                $remaining = trim(Str::substr($remaining, self::CharactersPerLine));

                continue;
            }

            $lines[] = Str::substr($remaining, 0, $breakAt);
            $remaining = trim(Str::substr($remaining, $breakAt + 1));
        }

        return $lines;
    }

    /**
     * @return list<string>
     */
    private function hardWrap(string $message): array
    {
        $message = trim($message);

        if ($message === '') {
            return [];
        }

        $lines = [];
        $length = Str::length($message);

        for ($offset = 0; $offset < $length; $offset += self::CharactersPerLine) {
            $lines[] = Str::substr($message, $offset, self::CharactersPerLine);
        }

        return $lines;
    }
}
