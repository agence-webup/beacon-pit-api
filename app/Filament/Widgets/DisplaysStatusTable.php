<?php

namespace App\Filament\Widgets;

use App\Filament\Actions\BroadcastActions;
use App\Models\Display;
use App\Models\DisplayStream;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;

/**
 * State of each panel: online or not, what it shows, and quick actions.
 */
class DisplaysStatusTable extends TableWidget
{
    protected static ?int $sort = -2;

    protected int|string|array $columnSpan = 'full';

    protected static ?string $heading = 'État des panneaux';

    protected ?string $pollingInterval = '10s';

    public function table(Table $table): Table
    {
        return $table
            ->query(fn () => Display::query()->whereBelongsTo(auth()->user())->with('stream.content', 'stream.playlist', 'stream.history')->orderBy('name'))
            ->paginated(false)
            ->emptyStateHeading('Aucun panneau configuré')
            ->columns([
                TextColumn::make('name')->label('Panneau')->description(fn (Display $record): string => $record->identifier),
                TextColumn::make('status')
                    ->label('Statut')
                    ->badge()
                    ->state(fn (Display $record): string => match (true) {
                        ! $record->enabled => 'Désactivé',
                        $record->isOnline() => 'En ligne',
                        default => 'Hors ligne',
                    })
                    ->color(fn (string $state): string => match ($state) {
                        'En ligne' => 'success',
                        'Hors ligne' => 'danger',
                        default => 'gray',
                    }),
                TextColumn::make('client_version')
                    ->label('Version')
                    ->placeholder('—')
                    ->description(fn (Display $record): ?string => $record->clientLastError()['message'] ?? null)
                    ->color(fn (Display $record): ?string => $record->clientLastError() === null ? null : 'danger'),
                TextColumn::make('last_seen_at')
                    ->label('Dernière activité')
                    ->state(fn (Display $record): string => $record->last_seen_at?->diffForHumans() ?? 'Jamais connecté'),
                TextColumn::make('current_content')
                    ->label('Affiche')
                    ->state(function (Display $record): string {
                        $stream = $record->stream;

                        if ($stream === null) {
                            return 'Rien';
                        }

                        $scheduled = $stream->source === DisplayStream::Scheduled ? ' (programmée)' : '';
                        $name = $stream->playlist === null
                            ? ($stream->content->name ?? $stream->history?->content_name ?? 'Contenu supprimé')
                            : "Playlist {$stream->playlist->name} › ".($stream->content->name ?? '…');

                        return $stream->expires_at === null
                            ? $name.$scheduled
                            : "{$name} (jusqu’à ".$stream->expires_at->timezone(config('app.display_timezone'))->format('H:i:s').')';
                    }),
            ])
            ->recordActions([
                BroadcastActions::showOnDisplay()->iconButton()->hiddenLabel()->tooltip('Diffuser un contenu'),
                BroadcastActions::playPlaylistOnDisplay()->iconButton()->hiddenLabel()->tooltip('Diffuser une playlist'),
                BroadcastActions::stop()->iconButton()->hiddenLabel()->tooltip('Effacer le panneau'),
            ]);
    }
}
