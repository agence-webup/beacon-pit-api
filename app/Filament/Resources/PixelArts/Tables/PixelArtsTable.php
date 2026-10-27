<?php

namespace App\Filament\Resources\PixelArts\Tables;

use App\Filament\Resources\PixelArts\PixelArtResource;
use App\Models\PixelArt;
use App\Support\Locale;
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
                    ->label(__('Aperçu'))
                    ->view('filament.pixel-arts.thumbnail'),
                TextColumn::make('name')
                    ->label(__('Nom'))
                    ->placeholder('—')
                    ->searchable(),
                TextColumn::make('source')->visibleFrom('sm')
                    ->label(__('Origine'))
                    ->badge()
                    ->formatStateUsing(fn (PixelArt $record): string => $record->sourceLabel())
                    ->color(fn (PixelArt $record): string => $record->isDrawnInAdmin() ? 'primary' : 'gray')
                    ->sortable(),
                TextColumn::make('user.name')->visibleFrom('sm')->label(__('Auteur'))->placeholder('—'),
                TextColumn::make('updated_at')->visibleFrom('sm')->label(__('Modifié le'))->dateTime(Locale::localizeDate('d/m/Y H:i'))->sortable(),
            ])
            ->filters([
                SelectFilter::make('source')
                    ->label(__('Origine'))
                    ->options([
                        PixelArt::SourceWebsite => __('Site'),
                        PixelArt::SourceAdmin => __('Admin'),
                    ])
                    ->default(PixelArt::SourceAdmin),
            ])
            ->defaultSort('updated_at', 'desc')
            ->recordUrl(fn (PixelArt $record): string => PixelArtResource::getUrl('view', ['record' => $record]))
            ->recordActions([
                Action::make('edit')
                    ->label(__('Modifier'))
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
            ->label(__('Dupliquer pour modifier'))
            ->icon(Heroicon::OutlinedDocumentDuplicate)
            ->visible(fn (): bool => auth()->user()->can('create', PixelArt::class))
            ->url(fn (PixelArt $record): string => PixelArtResource::getUrl('create', ['duplicate' => $record->id]));
    }

    /**
     * What happens to the contents that show the drawing: they stay empty until another drawing is picked.
     */
    public static function deletionWarning(PixelArt $pixelArt): string
    {
        $names = $pixelArt->contentNamesUsing();

        if ($names === []) {
            return __('Aucun contenu ne l’utilise. Cette action est définitive.');
        }

        return count($names) === 1
            ? __('1 contenu affiche ce dessin : :names. Il sera vide tant qu’un autre dessin n’est pas choisi. Cette action est définitive.', ['names' => $names[0]])
            : __(':count contenus affichent ce dessin : :names. Ils seront vides tant qu’un autre dessin n’est pas choisi. Cette action est définitive.', ['count' => count($names), 'names' => implode(', ', $names)]);
    }
}
