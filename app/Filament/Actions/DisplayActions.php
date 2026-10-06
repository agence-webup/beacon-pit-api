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
            ->label(fn (Display $record): string => filled($record->token_hash) ? 'Régénérer le token' : 'Générer un token')
            ->icon(Heroicon::OutlinedKey)
            ->color(fn (Display $record): string => filled($record->token_hash) ? 'warning' : 'primary')
            ->requiresConfirmation()
            ->modalHeading('Générer un token Raspberry')
            ->modalDescription('Un nouveau token remplace le précédent, qui cessera immédiatement de fonctionner.')
            ->modalSubmitActionLabel('Générer')
            ->action(function (Display $record, Component $livewire, Set $set): void {
                TokenReveal::show($livewire, "Token de « {$record->name} »", $record->generateToken());
                $set('token_prefix', $record->maskedToken());
            });
    }
}
