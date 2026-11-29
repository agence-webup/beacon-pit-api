<?php

namespace App\Filament\Resources\Contents\Schemas;

use App\Models\Composition;
use App\Models\Content;
use App\Support\Composition\CompositionRenderer;
use App\Support\Composition\DisplaySizes;
use App\Support\ContentType;
use App\Support\Modules\ContentModuleFormState;
use App\Support\Modules\Definitions\CompositionModuleDefinition;
use App\Support\Modules\ModuleRegistry;
use App\Support\Preview\ModulePreview;
use App\Support\Preview\Panel;
use App\Support\Preview\PanelPreview;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Components\ViewField;
use Filament\Schemas\Components\Flex;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Illuminate\Validation\Rule;

class ContentForm
{
    public static function configure(Schema $schema): Schema
    {
        $formState = app(ContentModuleFormState::class);
        $modules = app(ModuleRegistry::class);
        $parameters = app(ModuleParameterFields::class);
        $preview = app(ModulePreview::class);

        return $schema
            ->columns(1)
            ->components([
                Section::make(__('Informations générales'))
                    ->schema([
                        TextInput::make('name')
                            ->label(__('Nom'))
                            ->required()
                            ->maxLength(255)
                            ->placeholder(__('Météo du jour')),
                        Textarea::make('description')
                            ->label(__('Description'))
                            ->rows(3)
                            ->maxLength(65535)
                            ->columnSpanFull(),
                        Toggle::make('enabled')
                            ->label(__('Activé'))
                            ->default(true),
                    ])
                    ->columns(2),
                Section::make(__('Affichage'))
                    ->description(__('Le rectangle noir montre le contenu au format :dimensions, celui des modules.', ['dimensions' => Panel::Width.'×'.Panel::Height]))
                    ->schema([
                        Group::make([
                            ViewField::make('preset')
                                ->label(__('Que souhaitez-vous afficher ?'))
                                ->view('filament.contents.module-choice')
                                ->viewData(fn (): array => [
                                    'choices' => $formState->choices(),
                                    'cardMinWidth' => 240,
                                ])
                                ->default('datetime')
                                ->live()
                                ->required()
                                ->rules(function (mixed $record) use ($formState): array {
                                    $allowed = $formState->choiceKeys();

                                    if ($record instanceof Content && $record->exists && $record->moduleSettings() === null) {
                                        $allowed[] = ContentModuleFormState::Free;
                                    }

                                    return [
                                        Rule::in($allowed),
                                    ];
                                })
                                ->afterStateUpdated(function (Set $set, Get $get, ?string $state) use ($formState): void {
                                    self::clearParameters($set, $get);

                                    if (! is_string($state) || $state === ContentModuleFormState::Free || $state === ContentModuleFormState::Custom) {
                                        $set('module', null);

                                        return;
                                    }

                                    $resolved = $formState->resolve($state, null, []);
                                    $set('module', $resolved['module']);
                                    self::fillParameters($set, $formState->forForm($resolved['module'], $resolved['parameters']));
                                })
                                ->columnSpanFull(),
                            Select::make('module')
                                ->label(__('Module'))
                                ->options($modules->labels())
                                ->native(false)
                                ->searchable()
                                ->live()
                                ->visible(fn (Get $get): bool => ContentModuleFormState::OffersCustomModules && $get('preset') === ContentModuleFormState::Custom)
                                ->required(fn (Get $get): bool => ContentModuleFormState::OffersCustomModules && $get('preset') === ContentModuleFormState::Custom)
                                ->dehydrated(fn (Get $get): bool => ContentModuleFormState::OffersCustomModules && $get('preset') === ContentModuleFormState::Custom)
                                ->rules(fn (Get $get): array => ContentModuleFormState::OffersCustomModules && $get('preset') === ContentModuleFormState::Custom
                                    ? [Rule::in($modules->types())]
                                    : [])
                                ->afterStateUpdated(function (Set $set, Get $get, ?string $state) use ($modules): void {
                                    if ($get('preset') !== ContentModuleFormState::Custom) {
                                        return;
                                    }

                                    self::clearParameters($set, $get);

                                    if (! is_string($state) || ! $modules->has($state)) {
                                        return;
                                    }

                                    self::fillParameters($set, $modules->defaultParametersFor($state));
                                })
                                ->columnSpanFull(),
                        ])
                            ->columnSpanFull(),
                        Section::make(__('Réglages'))
                            ->schema([
                                Flex::make([
                                    Group::make(function (Get $get) use ($formState, $parameters): array {
                                        $module = self::selectedModule($get, $formState);

                                        if ($module !== null) {
                                            return [...$parameters->componentsFor($module), ...self::previewSizeSelect($module)];
                                        }

                                        if (! ContentModuleFormState::OffersFreeElements || $get('preset') !== ContentModuleFormState::Free) {
                                            return [];
                                        }

                                        return [
                                            Select::make('content_type')
                                                ->label(__('Type'))
                                                ->options(ContentType::selectableLabels())
                                                ->required()
                                                ->native(false)
                                                ->searchable()
                                                ->rules([
                                                    Rule::in(ContentType::all()),
                                                ])
                                                ->helperText(__('Les éléments graphiques se règlent après l’enregistrement.')),
                                        ];
                                    })
                                        ->columns(2)
                                        ->extraAttributes(['class' => 'min-w-0 w-full lg:max-w-2xl']),
                                    View::make('filament.contents.module-preview')
                                        ->viewData(fn (Get $get, mixed $record): array => self::modulePreviewViewData(
                                            $get,
                                            $record,
                                            $formState,
                                            $modules,
                                            $preview,
                                        ))
                                        ->grow(),
                                ])
                                    ->from('lg'),
                            ])
                            ->columnSpanFull()
                            ->columns(1),
                    ])
                    ->columns(1),
            ]);
    }

    private static function clearParameters(Set $set, Get $get): void
    {
        $current = $get('parameters');

        if (! is_array($current)) {
            return;
        }

        foreach (array_keys($current) as $key) {
            $set('parameters.'.$key, null);
        }
    }

    /**
     * @param  array<string, mixed>  $parameters
     */
    private static function fillParameters(Set $set, array $parameters): void
    {
        foreach ($parameters as $key => $value) {
            $set('parameters.'.$key, $value);
        }
    }

    private static function selectedModule(Get $get, ContentModuleFormState $formState): ?string
    {
        return $formState->resolve(
            is_string($get('preset')) ? $get('preset') : null,
            is_string($get('module')) ? $get('module') : null,
            [],
        )['module'];
    }

    /**
     * @return array{svg: string, caption: string, width: int, height: int, divided: bool}
     */
    private static function modulePreviewViewData(
        Get $get,
        mixed $record,
        ContentModuleFormState $formState,
        ModuleRegistry $modules,
        ModulePreview $preview,
    ): array {
        $resolved = $formState->resolve(
            is_string($get('preset')) ? $get('preset') : null,
            is_string($get('module')) ? $get('module') : null,
            is_array($get('parameters')) ? $get('parameters') : [],
        );

        if ($resolved['module'] === CompositionModuleDefinition::Key) {
            return self::compositionPreview($get, $resolved['parameters']);
        }

        if ($resolved['module'] !== null) {
            $label = $modules->get($resolved['module'])->label();

            return self::previewData(
                $preview->svg($resolved['module'], $resolved['parameters']),
                __(':module — aperçu au format :dimensions.', ['module' => $label, 'dimensions' => Panel::Width.'×'.Panel::Height]),
            );
        }

        if ($record instanceof Content && $record->exists) {
            return self::previewData(
                app(PanelPreview::class)->renderContent($record)->toSvg(Panel::Width * 4, Panel::Height * 4),
                __('Aperçu des éléments enregistrés, au format :dimensions.', ['dimensions' => Panel::Width.'×'.Panel::Height]),
            );
        }

        return self::previewData(
            $preview->svg(null),
            __('Le panneau reste vide tant qu’aucun élément n’est ajouté.'),
        );
    }

    /**
     * Which of the existing panel sizes a composition is previewed on; hidden while there is only one.
     *
     * @return list<Select>
     */
    private static function previewSizeSelect(string $module): array
    {
        $sizes = app(DisplaySizes::class)->available();

        if ($module !== CompositionModuleDefinition::Key || count($sizes) < 2) {
            return [];
        }

        $options = [];

        foreach ($sizes as $size) {
            $options[$size['width'].'x'.$size['height']] = $size['label'];
        }

        return [
            Select::make('preview_size')
                ->label(__('Aperçu sur le panneau'))
                ->options($options)
                ->default(array_key_first($options))
                ->native(false)
                ->selectablePlaceholder(false)
                ->live()
                ->dehydrated(false),
        ];
    }

    /**
     * @param  array<string, mixed>  $parameters
     * @return array{svg: string, caption: string, width: int, height: int, divided: bool}
     */
    private static function compositionPreview(Get $get, array $parameters): array
    {
        $sizes = app(DisplaySizes::class)->available();
        $chosen = $sizes[0];

        foreach ($sizes as $size) {
            if ($get('preview_size') === $size['width'].'x'.$size['height']) {
                $chosen = $size;
            }
        }

        $id = $parameters['composition_id'] ?? null;
        $composition = is_numeric($id) ? Composition::find((int) $id) : null;
        $widgets = $composition->widgets ?? [];

        return [
            'svg' => app(CompositionRenderer::class)->render($widgets, $chosen['width'], $chosen['height'])->toSvg(),
            'caption' => $composition === null
                ? __('Choisissez une composition pour la voir ici.')
                : __(':name — aperçu du panneau :panel.', ['name' => $composition->name, 'panel' => $chosen['label']]),
            'width' => $chosen['width'] * 4,
            'height' => $chosen['height'] * 4,
            'divided' => true,
        ];
    }

    /**
     * @return array{svg: string, caption: string, width: int, height: int, divided: bool}
     */
    private static function previewData(string $svg, string $caption): array
    {
        return [
            'svg' => $svg,
            'caption' => $caption,
            'width' => Panel::Width * 4,
            'height' => Panel::Height * 4,
            'divided' => true,
        ];
    }
}
