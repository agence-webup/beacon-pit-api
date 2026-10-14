<?php

namespace App\Filament\Resources\Contents\Tables;

use App\Filament\Actions\BroadcastActions;
use App\Filament\Resources\Contents\ContentResource;
use App\Models\Content;
use App\Support\ContentType;
use App\Support\Modules\ModuleRegistry;
use App\Support\Preview\Panel;
use App\Support\Preview\PanelPreview;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ViewColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class ContentsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                ViewColumn::make('preview')
                    ->label('Aperçu')
                    ->view('filament.history.snapshot', fn (Content $record): array => [
                        'svg' => app(PanelPreview::class)->renderContent($record)->toSvg(Panel::Width * 2, Panel::Height * 2),
                        'width' => Panel::Width * 2,
                        'height' => Panel::Height * 2,
                    ]),
                TextColumn::make('name')
                    ->label('Nom')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('content_type')->visibleFrom('sm')
                    ->label('Type')
                    ->formatStateUsing(fn (string $state): string => ContentType::label($state))
                    ->badge()
                    ->sortable()
                    ->searchable(),
                TextColumn::make('module')->visibleFrom('sm')
                    ->label('Module')
                    ->state(function (Content $record): string {
                        $settings = $record->moduleSettings();

                        if ($settings === null) {
                            return 'Éléments libres';
                        }

                        $modules = app(ModuleRegistry::class);

                        return $modules->has($settings->module)
                            ? $modules->get($settings->module)->label()
                            : $settings->module;
                    }),
                IconColumn::make('enabled')
                    ->label('Activé')
                    ->boolean(),
                TextColumn::make('elements_count')->visibleFrom('sm')
                    ->label('Éléments')
                    ->counts('elements')
                    ->sortable(),
                TextColumn::make('created_at')
                    ->label('Créé le')
                    ->dateTime('d/m/Y H:i')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('updated_at')->visibleFrom('sm')
                    ->label('Modifié le')
                    ->dateTime('d/m/Y H:i')
                    ->sortable(),
            ])
            ->emptyStateHeading('Aucun contenu')
            ->emptyStateDescription('Un contenu est ce qu’un panneau affiche : horloge, météo, texte, image, composition…')
            ->defaultSort('name')
            ->filters([
                TernaryFilter::make('enabled')->label('Activé'),
                SelectFilter::make('module')
                    ->label('Module')
                    ->options(fn (): array => app(ModuleRegistry::class)->labels())
                    ->query(fn (Builder $query, array $data): Builder => filled($data['value'] ?? null)
                        ? $query->where('settings->module', $data['value'])
                        : $query),
            ])
            ->recordUrl(fn (Content $record): string => ContentResource::getUrl('view', ['record' => $record]))
            ->recordActions([
                BroadcastActions::showContent()
                    ->iconButton()
                    ->hiddenLabel()
                    ->tooltip('Diffuser'),
                EditAction::make()
                    ->iconButton()
                    ->hiddenLabel()
                    ->tooltip('Modifier'),
            ]);
    }
}
