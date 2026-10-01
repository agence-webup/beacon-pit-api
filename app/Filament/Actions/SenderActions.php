<?php

namespace App\Filament\Actions;

use App\Models\AuthorizedSender;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\HtmlString;

/**
 * Actions on an authorized sender's secret key.
 */
final class SenderActions
{
    public static function regenerateToken(): Action
    {
        return Action::make('regenerateToken')
            ->label('Régénérer la clé')
            ->icon(Heroicon::OutlinedKey)
            ->color('warning')
            ->requiresConfirmation()
            ->modalHeading('Régénérer la clé ?')
            ->modalDescription('L’ancienne clé cessera immédiatement de fonctionner : l’émetteur devra être reconfiguré avec la nouvelle.')
            ->modalSubmitActionLabel('Régénérer')
            ->action(function (AuthorizedSender $record): void {
                self::notifyToken($record, $record->generateToken());
            });
    }

    /**
     * Shows the plain key once: only its hash is stored, so it cannot be displayed again.
     */
    public static function notifyToken(AuthorizedSender $sender, string $token): void
    {
        Notification::make()
            ->title("Clé de « {$sender->name} »")
            ->body(new HtmlString('Copiez-la maintenant, elle ne sera plus affichée :<br><code style="word-break: break-all; user-select: all;">'.e($token).'</code>'))
            ->success()
            ->persistent()
            ->send();
    }
}
