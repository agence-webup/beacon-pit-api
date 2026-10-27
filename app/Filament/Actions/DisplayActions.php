<?php

namespace App\Filament\Actions;

use App\Models\Display;
use Filament\Actions\Action;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Support\Icons\Heroicon;
use Livewire\Component;

/**
 * Actions on a display's Raspberry token.
 */
final class DisplayActions
{
    public static function generateToken(): Action
    {
        return Action::make('generateDisplayToken')
            ->label(fn (Display $record): string => filled($record->token_hash) ? __('Régénérer la clé') : __('Générer une clé'))
            ->icon(Heroicon::OutlinedKey)
            ->color(fn (Display $record): string => filled($record->token_hash) ? 'warning' : 'primary')
            ->requiresConfirmation()
            ->modalHeading(__('Générer la clé du Raspberry'))
            ->modalDescription(__('Une nouvelle clé remplace la précédente, qui cessera immédiatement de fonctionner.'))
            ->modalSubmitActionLabel(__('Générer'))
            ->action(function (Display $record, Component $livewire, Set $set): void {
                TokenReveal::show($livewire, __('Clé de « :name »', ['name' => $record->name]), $record->generateToken());
                $set('token_prefix', $record->maskedToken());
            });
    }
}
