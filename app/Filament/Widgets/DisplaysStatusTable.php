<?php

namespace App\Filament\Widgets;

use App\Filament\Actions\BroadcastActions;
use App\Filament\Resources\Displays\DisplayResource;
use App\Models\Display;
use App\Models\DisplayStream;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ViewColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;

/**
 * State of each panel: online or not, what it shows, and quick actions.
 */
class DisplaysStatusTable extends TableWidget
{
    protected static ?int $sort = -5;

    protected int|string|array $columnSpan = 'full';

    protected static ?string $heading = 'État des panneaux';

    protected ?string $pollingInterval = '10s';

    public function table(Table $table): Table
    {
        return $table
            ->query(fn () => Display::query()->with('stream.content', 'stream.playlist', 'stream.history', 'latestHistory.snapshot')->orderBy('name'))
            ->paginated(false)
            ->recordUrl(fn (Display $record): string => DisplayResource::getUrl('view', ['record' => $record]))
            ->emptyStateHeading('Aucun panneau configuré')
            ->columns([
                // The exact image last sent (an alert only while it is active); a cleared panel shows black.
                ViewColumn::make('screen')
                    ->label('Écran')
                    ->view('filament.history.snapshot', fn (Display $record): array => self::screen($record)),
                TextColumn::make('name')->label('Panneau')->description(fn (Display $record): string => $record->identifier),
                TextColumn::make('status')
                    ->label('Statut')
                    ->badge()
                    ->state(fn (Display $record): string => $record->statusLabel())
                    ->color(fn (Display $record): string => $record->statusColor()),
                TextColumn::make('client_version')->visibleFrom('sm')
                    ->label('Version')
                    ->placeholder('—')
                    ->description(fn (Display $record): ?string => $record->clientLastError()['message'] ?? null)
                    ->color(fn (Display $record): ?string => $record->clientLastError() === null ? null : 'danger'),
                TextColumn::make('last_seen_at')->visibleFrom('sm')
                    ->label('Dernière activité')
                    ->state(fn (Display $record): string => $record->last_seen_at?->diffForHumans() ?? 'Jamais connecté'),
                TextColumn::make('current_content')->visibleFrom('sm')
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

    /**
     * @return array{svg: string, width: int, height: int}
     */
    private static function screen(Display $record): array
    {
        // Same width for every panel, whatever its size, so the column stays narrow.
        $width = 128;
        $height = (int) round($width * $record->height / max(1, $record->width));
        $snapshot = $record->stream === null ? null : $record->shownHistory()?->snapshot;

        return [
            'svg' => $snapshot?->buffer()->toSvg($width, $height) ?? '',
            'width' => $width,
            'height' => $height,
        ];
    }
}
