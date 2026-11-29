<?php

namespace App\Filament\Actions;

use App\Models\Content;
use App\Models\Display;
use App\Models\DisplayHistory;
use App\Models\Playlist;
use App\Support\Display\DisplayBroadcaster;
use App\Support\Display\DisplayBroadcastException;
use App\Support\Display\PlaylistAssignments;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Illuminate\Database\Eloquent\Builder;

/**
 * Admin actions that push a content to a panel, the equivalent of display:send.
 */
final class BroadcastActions
{
    /**
     * Pick a content to show on one display (display page or list).
     */
    public static function showOnDisplay(): Action
    {
        return Action::make('showContent')
            ->label(__('Diffuser'))
            ->icon('heroicon-o-play')
            ->modalHeading(__('Diffuser un contenu'))
            ->modalDescription(__('Le contenu reste affiché jusqu’à ce qu’un autre le remplace, sauf si une durée est indiquée.'))
            ->modalSubmitActionLabel(__('Diffuser'))
            ->schema([
                Select::make('content_id')
                    ->label(__('Contenu'))
                    ->options(fn (): array => Content::query()->where('enabled', true)->orderBy('name')->pluck('name', 'id')->all())
                    ->searchable()
                    ->required(),
                self::durationField(),
            ])
            ->action(function (Display $record, array $data): void {
                $content = Content::query()->find($data['content_id']);

                if ($content === null) {
                    self::failed(__('Contenu introuvable.'));

                    return;
                }

                self::broadcast([$record], $content, self::duration($data));
            });
    }

    /**
     * Pick the displays that should show one content (content page or list).
     */
    public static function showContent(): Action
    {
        return Action::make('showOnDisplays')
            ->label(__('Diffuser'))
            ->icon('heroicon-o-play')
            ->modalHeading(__('Diffuser ce contenu'))
            ->modalDescription(__('Le contenu reste affiché jusqu’à ce qu’un autre le remplace, sauf si une durée est indiquée.'))
            ->modalSubmitActionLabel(__('Diffuser'))
            ->visible(fn (Content $record): bool => $record->enabled)
            ->schema([
                Select::make('display_ids')
                    ->label(__('Panneaux'))
                    ->multiple()
                    ->options(fn (): array => self::displays()->pluck('name', 'id')->all())
                    ->default(fn (): array => self::displays()->count() === 1 ? self::displays()->pluck('id')->all() : [])
                    ->required(),
                self::durationField(),
            ])
            ->action(function (Content $record, array $data): void {
                $displays = self::displays()->whereIn('id', $data['display_ids'])->get()->all();

                self::broadcast($displays, $record, self::duration($data));
            });
    }

    /**
     * Pick a playlist to play on one display.
     */
    public static function playPlaylistOnDisplay(): Action
    {
        return Action::make('playPlaylist')
            ->label(__('Diffuser une playlist'))
            ->icon('heroicon-o-queue-list')
            ->modalHeading(__('Diffuser une playlist'))
            ->modalDescription(__('Les contenus défilent dans l’ordre, chacun pendant sa durée, en boucle.'))
            ->modalSubmitActionLabel(__('Diffuser'))
            ->schema([
                Select::make('playlist_id')
                    ->label(__('Playlist'))
                    ->options(fn (): array => Playlist::query()->where('enabled', true)->orderBy('name')->pluck('name', 'id')->all())
                    ->searchable()
                    ->required(),
                self::durationField(),
            ])
            ->action(function (Display $record, array $data): void {
                $playlist = Playlist::query()->find($data['playlist_id']);

                if ($playlist === null) {
                    self::failed(__('Playlist introuvable.'));

                    return;
                }

                self::broadcastPlaylist([$record], $playlist, self::duration($data));
            });
    }

    /**
     * Pick the displays that should play one playlist.
     */
    public static function playPlaylist(): Action
    {
        return Action::make('playOnDisplays')
            ->label(__('Diffuser'))
            ->icon('heroicon-o-play')
            ->modalHeading(__('Diffuser cette playlist'))
            ->modalDescription(__('Les contenus défilent dans l’ordre, chacun pendant sa durée, en boucle.'))
            ->modalSubmitActionLabel(__('Diffuser'))
            ->visible(fn (Playlist $record): bool => $record->enabled)
            ->schema([
                Select::make('display_ids')
                    ->label(__('Panneaux'))
                    ->multiple()
                    ->options(fn (): array => self::displays()->pluck('name', 'id')->all())
                    ->default(fn (): array => self::displays()->count() === 1 ? self::displays()->pluck('id')->all() : [])
                    ->required(),
                self::durationField(),
            ])
            ->action(function (Playlist $record, array $data): void {
                $displays = self::displays()->whereIn('id', $data['display_ids'])->get()->all();

                self::broadcastPlaylist($displays, $record, self::duration($data));
            });
    }

    /**
     * Show a history entry again on the displays of your choice: the exact image that was sent.
     */
    public static function replay(): Action
    {
        return Action::make('replay')
            ->label(__('Rejouer'))
            ->icon('heroicon-o-arrow-path')
            ->modalHeading(__('Rejouer cet affichage'))
            ->modalDescription(__('Le panneau affiche exactement la même image, comme une diffusion manuelle : elle reste affichée jusqu’à ce qu’un autre contenu la remplace, sauf si une durée est indiquée.'))
            ->modalSubmitActionLabel(__('Rejouer'))
            ->schema([
                Select::make('display_ids')
                    ->label(__('Panneaux'))
                    ->multiple()
                    ->options(fn (): array => self::displays()->pluck('name', 'id')->all())
                    ->default(fn (DisplayHistory $record): array => self::displays()->whereKey($record->display_id)->pluck('id')->all())
                    ->required(),
                self::durationField(),
            ])
            ->action(function (DisplayHistory $record, array $data): void {
                $displays = self::displays()->whereIn('id', $data['display_ids'])->get()->all();
                $duration = self::duration($data);
                $broadcaster = app(DisplayBroadcaster::class);
                $sent = [];

                foreach ($displays as $display) {
                    try {
                        $broadcaster->replay($display, $record, $duration);
                        $sent[] = $display->name;
                    } catch (DisplayBroadcastException $exception) {
                        self::failed("{$display->name} : {$exception->getMessage()}");
                    }
                }

                if ($sent === []) {
                    return;
                }

                Notification::make()
                    ->title(__('Affichage rejoué'))
                    ->body($duration === null ? __(':displays — jusqu’au prochain contenu.', ['displays' => implode(', ', $sent)]) : __(':displays — pendant :duration s.', ['displays' => implode(', ', $sent), 'duration' => $duration]))
                    ->success()
                    ->send();
            });
    }

    /**
     * Blank a display and forget what it was showing.
     */
    public static function stop(): Action
    {
        return Action::make('stopDisplay')
            ->label(__('Effacer le panneau'))
            ->icon('heroicon-o-stop')
            ->color('gray')
            ->requiresConfirmation()
            ->modalHeading(__('Effacer le panneau'))
            ->modalDescription(__('Le panneau devient noir et ne réaffichera rien tant qu’un contenu n’est pas diffusé, sauf si une playlist programmée est valable : elle reprend alors.'))
            ->modalSubmitActionLabel(__('Effacer'))
            ->action(function (Display $record): void {
                app(DisplayBroadcaster::class)->stop($record);

                $resumes = app(PlaylistAssignments::class)->activeFor($record) !== null;

                Notification::make()
                    ->title($resumes ? __('Playlist programmée reprise') : __('Panneau effacé'))
                    ->success()
                    ->send();
            });
    }

    /**
     * @return Builder<Display>
     */
    private static function displays()
    {
        return Display::query()->where('enabled', true)->orderBy('name');
    }

    private static function durationField(): TextInput
    {
        return TextInput::make('duration')
            ->label(__('Durée (secondes)'))
            ->numeric()
            ->integer()
            ->minValue(1)
            ->placeholder(__('Illimitée'))
            ->helperText(__('Laisser vide pour un affichage continu. Avec une durée, le panneau revient ensuite au contenu précédent.'));
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private static function duration(array $data): ?int
    {
        $duration = $data['duration'] ?? null;

        return $duration === null || $duration === '' ? null : (int) $duration;
    }

    /**
     * @param  list<Display>  $displays
     */
    private static function broadcast(array $displays, Content $content, ?int $duration): void
    {
        $broadcaster = app(DisplayBroadcaster::class);
        $sent = [];

        foreach ($displays as $display) {
            try {
                $broadcaster->show($display, $content, $duration);
                $sent[] = $display->name;
            } catch (DisplayBroadcastException $exception) {
                self::failed("{$display->name} : {$exception->getMessage()}");
            }
        }

        if ($sent === []) {
            return;
        }

        Notification::make()
            ->title(__('« :name » diffusé', ['name' => $content->name]))
            ->body($duration === null ? __(':displays — jusqu’au prochain contenu.', ['displays' => implode(', ', $sent)]) : __(':displays — pendant :duration s.', ['displays' => implode(', ', $sent), 'duration' => $duration]))
            ->success()
            ->send();
    }

    /**
     * @param  list<Display>  $displays
     */
    private static function broadcastPlaylist(array $displays, Playlist $playlist, ?int $duration): void
    {
        $broadcaster = app(DisplayBroadcaster::class);
        $sent = [];

        foreach ($displays as $display) {
            try {
                $broadcaster->showPlaylist($display, $playlist, $duration);
                $sent[] = $display->name;
            } catch (DisplayBroadcastException $exception) {
                self::failed("{$display->name} : {$exception->getMessage()}");
            }
        }

        if ($sent === []) {
            return;
        }

        Notification::make()
            ->title(__('Playlist « :name » diffusée', ['name' => $playlist->name]))
            ->body($duration === null ? __(':displays — en boucle jusqu’au prochain contenu.', ['displays' => implode(', ', $sent)]) : __(':displays — pendant :duration s.', ['displays' => implode(', ', $sent), 'duration' => $duration]))
            ->success()
            ->send();
    }

    private static function failed(string $message): void
    {
        Notification::make()->title(__('Diffusion impossible'))->body($message)->danger()->send();
    }
}
