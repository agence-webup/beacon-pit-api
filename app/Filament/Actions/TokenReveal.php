<?php

namespace App\Filament\Actions;

use Livewire\Component;

/**
 * Shows a freshly issued key in a blocking modal ({@see resources/views/filament/tokens/reveal.blade.php}).
 *
 * Only a hash is stored, so this is the one time the plain text can be read.
 */
final class TokenReveal
{
    /**
     * For a request that stays on the page (the browser opens the modal right away).
     */
    public static function show(Component $livewire, string $title, string $token): void
    {
        $livewire->dispatch('token-generated', title: $title, token: $token);
    }

    /**
     * For a request that redirects (the next page load opens the modal once).
     */
    public static function showAfterRedirect(string $title, string $token): void
    {
        session()->flash('token_reveal', ['title' => $title, 'token' => $token]);
    }
}
