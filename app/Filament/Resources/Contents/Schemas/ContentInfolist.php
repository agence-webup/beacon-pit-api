<?php

namespace App\Filament\Resources\Contents\Schemas;

use App\Models\Content;
use App\Models\ContentElement;
use App\Support\ContentElementType;
use App\Support\ContentType;
use App\Support\Modules\ContentModuleFormState;
use App\Support\Modules\ModuleRegistry;
use App\Support\Preview\Panel;
use App\Support\Preview\PanelPreview;
use Filament\Infolists\Components\IconEntry;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\RepeatableEntry\TableColumn;
use Filament\Infolists\Components\TextEntry;
use Filament\Infolists\Components\ViewEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class ContentInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Informations générales')
                    ->columns(2)
                    ->schema([
                        TextEntry::make('name')
                            ->label('Nom'),
                        TextEntry::make('content_type')
                            ->label('Type')
                            ->formatStateUsing(fn (string $state): string => ContentType::label($state))
                            ->badge(),
                        IconEntry::make('enabled')
                            ->label('Activé')
                            ->boolean(),
                        TextEntry::make('description')
                            ->label('Description')
                            ->placeholder('—')
                            ->columnSpanFull(),
                    ]),
                Section::make('Panneau')
                    ->schema([
                        ViewEntry::make('panel')
                            ->hiddenLabel()
                            ->view('filament.contents.module-preview', fn (Content $record): array => [
                                'svg' => app(PanelPreview::class)->renderContent($record)->toSvg(Panel::Width * 4, Panel::Height * 4),
                                'caption' => 'Aperçu du panneau 64×32.',
                                'width' => Panel::Width * 4,
                                'height' => Panel::Height * 4,
                            ]),
                    ]),
                Section::make('Réglages du module')
                    ->visible(fn (Content $record): bool => $record->moduleSettings() !== null)
                    ->schema([
                        TextEntry::make('settings.module')
                            ->label('Module')
                            ->formatStateUsing(function (?string $state): string {
                                if (! is_string($state) || $state === '') {
                                    return '—';
                                }

                                $modules = app(ModuleRegistry::class);

                                return $modules->has($state) ? $modules->get($state)->label() : $state;
                            }),
                        TextEntry::make('settings.parameters')
                            ->label('Paramètres')
                            ->formatStateUsing(function (Content $record): string {
                                $settings = $record->moduleSettings();

                                if ($settings === null) {
                                    return '—';
                                }

                                return app(ContentModuleFormState::class)->describe($settings->module, $settings->parameters);
                            })
                            ->columnSpanFull(),
                    ]),
                Section::make('Éléments graphiques')
                    ->visible(fn (Content $record): bool => $record->moduleSettings() === null)
                    ->schema([
                        RepeatableEntry::make('elements')
                            ->hiddenLabel()
                            ->placeholder('Aucun élément pour ce contenu.')
                            ->table([
                                TableColumn::make('Ordre'),
                                TableColumn::make('Type'),
                                TableColumn::make('Position'),
                                TableColumn::make('Dimensions'),
                                TableColumn::make('Données'),
                            ])
                            ->schema([
                                TextEntry::make('sort_order')
                                    ->hiddenLabel(),
                                TextEntry::make('element_type')
                                    ->hiddenLabel()
                                    ->formatStateUsing(fn (string $state): string => ContentElementType::label($state)),
                                TextEntry::make('position')
                                    ->hiddenLabel()
                                    ->state(fn (ContentElement $record): string => $record->positionLabel()),
                                TextEntry::make('size')
                                    ->hiddenLabel()
                                    ->state(fn (ContentElement $record): string => $record->sizeLabel()),
                                TextEntry::make('data')
                                    ->hiddenLabel()
                                    ->formatStateUsing(function (?array $state): string {
                                        if ($state === null || $state === []) {
                                            return '—';
                                        }

                                        return json_encode($state, JSON_UNESCAPED_UNICODE);
                                    }),
                            ]),
                    ]),
                Section::make('Dates')
                    ->columns(2)
                    ->schema([
                        TextEntry::make('created_at')
                            ->label('Créé le')
                            ->dateTime('d/m/Y H:i'),
                        TextEntry::make('updated_at')
                            ->label('Modifié le')
                            ->dateTime('d/m/Y H:i'),
                    ]),
            ]);
    }
}
