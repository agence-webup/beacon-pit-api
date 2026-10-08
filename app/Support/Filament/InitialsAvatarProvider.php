<?php

namespace App\Support\Filament;

use Filament\AvatarProviders\Contracts\AvatarProvider;
use Illuminate\Database\Eloquent\Model;

/**
 * The initials of the person on a coloured disc, drawn here as a data URI.
 *
 * Filament's default provider asks a third-party site (ui-avatars.com) for the picture, which tells that site the
 * name of everyone using the admin and would be blocked by the Content-Security-Policy anyway.
 */
class InitialsAvatarProvider implements AvatarProvider
{
    public function get(Model $record): string
    {
        $name = trim((string) ($record->getAttribute('name') ?? $record->getAttribute('email') ?? '?'));
        $initials = mb_strtoupper(collect(preg_split('/\s+/u', $name, -1, PREG_SPLIT_NO_EMPTY) ?: ['?'])->take(2)->map(fn (string $word): string => mb_substr($word, 0, 1))->implode(''));
        $hue = hexdec(substr(md5($name), 0, 4)) % 360;

        $svg = sprintf(
            '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 64 64"><rect width="64" height="64" fill="hsl(%d,45%%,40%%)"/><text x="32" y="32" dy=".35em" text-anchor="middle" font-family="sans-serif" font-size="26" fill="#fff">%s</text></svg>',
            $hue,
            htmlspecialchars($initials, ENT_QUOTES | ENT_XML1),
        );

        return 'data:image/svg+xml;base64,'.base64_encode($svg);
    }
}
