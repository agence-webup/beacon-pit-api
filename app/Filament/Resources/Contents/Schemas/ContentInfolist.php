<?php

namespace App\Filament\Resources\Contents\Schemas;

use App\Models\Composition;
use App\Models\Content;
use App\Models\ContentElement;
use App\Support\Composition\CompositionRenderer;
use App\Support\Composition\DisplaySizes;
use App\Support\ContentElementType;
use App\Support\ContentType;
use App\Support\Modules\ContentModuleFormState;
use App\Support\Modules\Definitions\CompositionModuleDefinition;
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
                    ->extraAttributes(['class' => 'stretch-section'])
                    ->schema([
                        TextEntry::make('name')
                            ->label('Nom'),
                        TextEntry::make('content_type')
                            ->label('Type')
                            ->formatStateUsing(fn (string $state): string => ContentType::label($state))
                            ->badge(),
                        TextEntry::make('created_at')
                            ->label('Créé le')
                            ->dateTime('d/m/Y H:i'),
                        TextEntry::make('updated_at')
                            ->label('Modifié le')
                            ->dateTime('d/m/Y H:i'),
                        IconEntry::make('enabled')
                            ->label('Activé')
                            ->boolean(),
                        TextEntry::make('description')
                            ->label('Description')
                            ->placeholder('—')
                            ->columnSpanFull(),
                    ]),
                Section::make('Panneau')
                    ->extraAttributes(['class' => 'stretch-section'])
                    ->schema([
                        ViewEntry::make('panel')
                            ->hiddenLabel()
                            ->view('filament.contents.size-previews', fn (Content $record): array => [
                                'previews' => self::previews($record),
                            ]),
                    ]),
                Section::make('Réglages du module')
                    ->columnSpanFull()
                    ->columns(1)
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
                        TextEntry::make('module_parameters')
                            ->label('Paramètres')
                            ->state(function (Content $record): array {
                                $settings = $record->moduleSettings();

                                if ($settings === null) {
                                    return [];
                                }

                                return app(ContentModuleFormState::class)->parameterLines($settings->module, $settings->parameters);
                            })
                            ->listWithLineBreaks()
                            ->placeholder('—'),
                    ]),
                Section::make('Éléments graphiques')
                    ->columnSpanFull()
                    ->visible(fn (Content $record): bool => ContentModuleFormState::OffersFreeElements && $record->moduleSettings() === null)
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
            ]);
    }

    /**
     * The 64×32 preview of a content; a composition adapts, so it is shown once per panel size that exists.
     *
     * @return list<array{svg: string, caption: string, width: int, height: int}>
     */
    private static function previews(Content $record): array
    {
        $settings = $record->moduleSettings();
        $composition = $settings?->module === CompositionModuleDefinition::Key
            ? Composition::find((int) ($settings->parameters['composition_id'] ?? 0))
            : null;

        if ($composition === null) {
            return [[
                'svg' => app(PanelPreview::class)->renderContent($record)->toSvg(Panel::Width * 4, Panel::Height * 4),
                'caption' => 'Aperçu au format '.Panel::Width.'×'.Panel::Height.'.',
                'width' => Panel::Width * 4,
                'height' => Panel::Height * 4,
            ]];
        }

        return array_map(fn (array $size): array => [
            'svg' => app(CompositionRenderer::class)->render($composition->widgets, $size['width'], $size['height'])->toSvg(),
            'caption' => "Aperçu du panneau {$size['label']}.",
            'width' => $size['width'],
            'height' => $size['height'],
        ], app(DisplaySizes::class)->available());
    }
}
