<?php

namespace App\Filament\Resources\PixelArts\Tables;

use App\Filament\Resources\PixelArts\PixelArtResource;
use App\Models\PixelArt;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ViewColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class PixelArtsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                ViewColumn::make('thumbnail')
                    ->label('Aperçu')
                    ->view('filament.pixel-arts.thumbnail'),
                TextColumn::make('name')
                    ->label('Nom')
                    ->placeholder('—')
                    ->searchable(),
                TextColumn::make('source')->visibleFrom('sm')
                    ->label('Origine')
                    ->badge()
                    ->formatStateUsing(fn (PixelArt $record): string => $record->sourceLabel())
                    ->color(fn (PixelArt $record): string => $record->isDrawnInAdmin() ? 'primary' : 'gray')
                    ->sortable(),
                TextColumn::make('user.name')->visibleFrom('sm')->label('Auteur')->placeholder('—'),
                TextColumn::make('updated_at')->visibleFrom('sm')->label('Modifié le')->dateTime('d/m/Y H:i')->sortable(),
            ])
            ->filters([
                SelectFilter::make('source')
                    ->label('Origine')
                    ->options([
                        PixelArt::SourceWebsite => 'Site',
                        PixelArt::SourceAdmin => 'Admin',
                    ]),
            ])
            ->defaultSort('updated_at', 'desc')
            ->recordUrl(fn (PixelArt $record): string => PixelArtResource::getUrl('view', ['record' => $record]))
            ->recordActions([
                Action::make('edit')
                    ->label('Modifier')
                    ->icon(Heroicon::OutlinedPencilSquare)
                    ->iconButton()
                    ->visible(fn (PixelArt $record): bool => auth()->user()->can('update', $record))
                    ->url(fn (PixelArt $record): string => PixelArtResource::getUrl('edit', ['record' => $record])),
                self::duplicateAction()->iconButton(),
                DeleteAction::make()
                    ->iconButton()
                    ->modalDescription(fn (PixelArt $record): string => self::deletionWarning($record)),
            ]);
    }

    public static function duplicateAction(): Action
    {
        return Action::make('duplicate')
            ->label('Dupliquer pour modifier')
            ->icon(Heroicon::OutlinedDocumentDuplicate)
            ->visible(fn (): bool => auth()->user()->can('create', PixelArt::class))
            ->action(function (PixelArt $record) {
                $copy = $record->duplicateFor(auth()->user());

                return redirect(PixelArtResource::getUrl('edit', ['record' => $copy]));
            });
    }

    /**
     * What happens to the contents that show the drawing: they stay empty until another drawing is picked.
     */
    public static function deletionWarning(PixelArt $pixelArt): string
    {
        $names = $pixelArt->contentNamesUsing();

        if ($names === []) {
            return 'Aucun contenu ne l’utilise. Cette action est définitive.';
        }

        return count($names) === 1
            ? '1 contenu affiche ce dessin : '.$names[0].'. Il sera vide tant qu’un autre dessin n’est pas choisi. Cette action est définitive.'
            : count($names).' contenus affichent ce dessin : '.implode(', ', $names).'. Ils seront vides tant qu’un autre dessin n’est pas choisi. Cette action est définitive.';
    }
}
