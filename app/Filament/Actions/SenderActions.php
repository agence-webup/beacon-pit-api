<?php

namespace App\Filament\Actions;

use App\Models\AuthorizedSender;
use Closure;
use Filament\Actions\Action;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Support\Icons\Heroicon;
use Livewire\Component;

/**
 * Actions on an authorized sender's secret key.
 */
final class SenderActions
{
    public static function regenerateToken(): Action
    {
        return self::regenerateAction(fn (AuthorizedSender $record, Component $livewire) => TokenReveal::show($livewire, self::revealTitle($record), $record->generateToken()));
    }

    /**
     * The same action inside the edit form, which also refreshes the key start shown there.
     */
    public static function regenerateTokenInForm(): Action
    {
        return self::regenerateAction(function (AuthorizedSender $record, Component $livewire, Set $set): void {
            TokenReveal::show($livewire, self::revealTitle($record), $record->generateToken());
            $set('token_prefix', $record->maskedToken());
        });
    }

    private static function regenerateAction(Closure $action): Action
    {
        return Action::make('regenerateToken')
            ->label('Régénérer la clé')
            ->icon(Heroicon::OutlinedKey)
            ->color('warning')
            ->requiresConfirmation()
            ->modalHeading('Régénérer la clé ?')
            ->modalDescription('L’ancienne clé cessera immédiatement de fonctionner : l’émetteur devra être reconfiguré avec la nouvelle.')
            ->modalSubmitActionLabel('Régénérer')
            ->action($action);
    }

    public static function revealTitle(AuthorizedSender $sender): string
    {
        return "Clé de « {$sender->name} »";
    }
}
