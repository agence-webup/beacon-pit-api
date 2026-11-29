<?php

namespace App\Filament\Resources\Contents\Tables;

use App\Filament\Actions\BroadcastActions;
use App\Filament\Resources\Contents\ContentResource;
use App\Models\Content;
use App\Support\ContentType;
use App\Support\Locale;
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
                    ->label(__('Aperçu'))
                    ->view('filament.history.snapshot', fn (Content $record): array => [
                        'svg' => app(PanelPreview::class)->renderContent($record)->toSvg(Panel::Width * 2, Panel::Height * 2),
                        'width' => Panel::Width * 2,
                        'height' => Panel::Height * 2,
                    ]),
                TextColumn::make('name')
                    ->label(__('Nom'))
                    ->searchable()
                    ->sortable(),
                TextColumn::make('content_type')->visibleFrom('sm')
                    ->label(__('Type'))
                    ->formatStateUsing(fn (string $state): string => ContentType::label($state))
                    ->badge()
                    ->sortable()
                    ->searchable(),
                TextColumn::make('module')->visibleFrom('sm')
                    ->label(__('Module'))
                    ->state(function (Content $record): string {
                        $settings = $record->moduleSettings();

                        if ($settings === null) {
                            return __('Éléments libres');
                        }

                        $modules = app(ModuleRegistry::class);

                        return $modules->has($settings->module)
                            ? $modules->get($settings->module)->label()
                            : $settings->module;
                    }),
                IconColumn::make('enabled')
                    ->label(__('Activé'))
                    ->boolean(),
                TextColumn::make('elements_count')->visibleFrom('sm')
                    ->label(__('Éléments'))
                    ->counts('elements')
                    ->sortable(),
                TextColumn::make('created_at')
                    ->label(__('Créé le'))
                    ->dateTime(Locale::localizeDate('d/m/Y H:i'))
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('updated_at')->visibleFrom('sm')
                    ->label(__('Modifié le'))
                    ->dateTime(Locale::localizeDate('d/m/Y H:i'))
                    ->sortable(),
            ])
            ->emptyStateHeading(__('Aucun contenu'))
            ->emptyStateDescription(__('Un contenu est ce qu’un panneau affiche : horloge, météo, texte, image, composition…'))
            ->defaultSort('name')
            ->filters([
                TernaryFilter::make('enabled')->label(__('Activé')),
                SelectFilter::make('module')
                    ->label(__('Module'))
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
                    ->tooltip(__('Diffuser')),
                EditAction::make()
                    ->iconButton()
                    ->hiddenLabel()
                    ->tooltip(__('Modifier')),
            ]);
    }
}
