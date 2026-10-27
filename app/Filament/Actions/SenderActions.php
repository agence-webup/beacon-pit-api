<?php

namespace App\Filament\Actions;

use App\Models\AuthorizedSender;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\Toggle;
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
        return self::regenerateAction(fn (AuthorizedSender $record, Component $livewire, array $data) => TokenReveal::show($livewire, self::revealTitle($record), $record->generateToken(self::graceMinutes($data))));
    }

    /**
     * The same action inside the edit form, which also refreshes the key start shown there.
     */
    public static function regenerateTokenInForm(): Action
    {
        return self::regenerateAction(function (AuthorizedSender $record, Component $livewire, Set $set, array $data): void {
            TokenReveal::show($livewire, self::revealTitle($record), $record->generateToken(self::graceMinutes($data)));
            $set('token_prefix', $record->maskedToken());
            $set('token_expires_at', $record->token_expires_at);
        });
    }

    private static function regenerateAction(Closure $action): Action
    {
        return Action::make('regenerateToken')
            ->label(__('Régénérer la clé'))
            ->icon(Heroicon::OutlinedKey)
            ->color('warning')
            ->requiresConfirmation()
            ->modalHeading(__('Régénérer la clé ?'))
            ->modalDescription(__('Sauf si vous la gardez valable, l’ancienne clé cessera immédiatement de fonctionner : l’émetteur devra être reconfiguré avec la nouvelle.'))
            ->schema([
                Toggle::make('keep_previous')
                    ->label(__('Garder l’ancienne clé valable pendant la transition'))
                    ->helperText(fn (): string => __('Les deux clés fonctionnent pendant :duration, le temps de reconfigurer l’émetteur, puis l’ancienne s’arrête.', ['duration' => self::graceLabel()])),
            ])
            ->modalSubmitActionLabel(__('Régénérer'))
            ->action($action);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private static function graceMinutes(array $data): ?int
    {
        return ($data['keep_previous'] ?? false) ? max(0, (int) config('senders.rotation_grace_minutes', 1440)) : null;
    }

    private static function graceLabel(): string
    {
        $minutes = (int) config('senders.rotation_grace_minutes', 1440);

        return $minutes % 60 === 0 ? ($minutes / 60).' h' : $minutes.' min';
    }

    public static function revealTitle(AuthorizedSender $sender): string
    {
        return __('Clé de « :name »', ['name' => $sender->name]);
    }
}
