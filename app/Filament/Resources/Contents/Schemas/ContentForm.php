<?php

namespace App\Filament\Resources\Contents\Schemas;

use App\Models\Content;
use App\Support\ContentType;
use App\Support\Modules\ContentModuleFormState;
use App\Support\Modules\ModuleRegistry;
use App\Support\Preview\ModulePreview;
use App\Support\Preview\Panel;
use App\Support\Preview\PanelPreview;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Components\ViewField;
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
            ->components([
                Section::make('Informations générales')
                    ->schema([
                        TextInput::make('name')
                            ->label('Nom')
                            ->required()
                            ->maxLength(255)
                            ->placeholder('Météo du jour'),
                        Textarea::make('description')
                            ->label('Description')
                            ->rows(3)
                            ->maxLength(65535)
                            ->columnSpanFull(),
                        Toggle::make('enabled')
                            ->label('Activé')
                            ->default(true),
                    ])
                    ->columns(2),
                Section::make('Affichage')
                    ->description('Le rectangle noir est le panneau 64×32.')
                    ->schema([
                        ViewField::make('preset')
                            ->label('Que souhaitez-vous afficher ?')
                            ->view('filament.contents.module-choice')
                            ->viewData(fn (): array => [
                                'choices' => $formState->choices(),
                            ])
                            ->default('datetime')
                            ->live()
                            ->required()
                            ->rules([
                                Rule::in($formState->choiceKeys()),
                            ])
                            ->afterStateUpdated(function (Set $set, ?string $state) use ($formState): void {
                                if (! is_string($state) || $state === ContentModuleFormState::Free || $state === ContentModuleFormState::Custom) {
                                    $set('module', null);
                                    $set('parameters', []);

                                    return;
                                }

                                $resolved = $formState->resolve($state, null, []);
                                $set('module', $resolved['module']);
                                $set('parameters', $resolved['parameters']);
                            })
                            ->columnSpanFull(),
                        Select::make('module')
                            ->label('Module')
                            ->options($modules->labels())
                            ->native(false)
                            ->searchable()
                            ->live()
                            ->visible(fn (Get $get): bool => $get('preset') === ContentModuleFormState::Custom)
                            ->required(fn (Get $get): bool => $get('preset') === ContentModuleFormState::Custom)
                            ->dehydrated(fn (Get $get): bool => $get('preset') === ContentModuleFormState::Custom)
                            ->rules(fn (Get $get): array => $get('preset') === ContentModuleFormState::Custom
                                ? [Rule::in($modules->types())]
                                : [])
                            ->afterStateUpdated(function (Set $set, Get $get, ?string $state) use ($modules): void {
                                if ($get('preset') !== ContentModuleFormState::Custom) {
                                    return;
                                }

                                if (! is_string($state) || ! $modules->has($state)) {
                                    $set('parameters', []);

                                    return;
                                }

                                $set('parameters', $modules->defaultParametersFor($state));
                            })
                            ->columnSpanFull(),
                        View::make('filament.contents.module-preview')
                            ->viewData(function (Get $get, mixed $record) use ($formState, $modules, $preview): array {
                                $resolved = $formState->resolve(
                                    is_string($get('preset')) ? $get('preset') : null,
                                    is_string($get('module')) ? $get('module') : null,
                                    is_array($get('parameters')) ? $get('parameters') : [],
                                );

                                if ($resolved['module'] !== null) {
                                    $label = $modules->get($resolved['module'])->label();

                                    return self::previewData(
                                        $preview->svg($resolved['module'], $resolved['parameters']),
                                        $label.' — aperçu du panneau 64×32.',
                                    );
                                }

                                if ($record instanceof Content && $record->exists) {
                                    return self::previewData(
                                        app(PanelPreview::class)->renderContent($record)->toSvg(Panel::Width * 4, Panel::Height * 4),
                                        'Aperçu des éléments enregistrés, sur le panneau 64×32.',
                                    );
                                }

                                return self::previewData(
                                    $preview->svg(null),
                                    'Le panneau reste vide tant qu’aucun élément n’est ajouté.',
                                );
                            })
                            ->columnSpan(['default' => 1, 'lg' => 1]),
                        Group::make(function (Get $get) use ($formState, $parameters): array {
                            $module = self::selectedModule($get, $formState);

                            if ($module !== null) {
                                return $parameters->componentsFor($module);
                            }

                            if ($get('preset') !== ContentModuleFormState::Free) {
                                return [];
                            }

                            return [
                                Select::make('content_type')
                                    ->label('Type')
                                    ->options(ContentType::labels())
                                    ->required()
                                    ->native(false)
                                    ->searchable()
                                    ->rules([
                                        Rule::in(ContentType::all()),
                                    ])
                                    ->helperText('Les éléments graphiques se règlent après l’enregistrement.'),
                            ];
                        })
                            ->columns(2)
                            ->columnSpan(['default' => 1, 'lg' => 2]),
                    ])
                    ->columns(['default' => 1, 'lg' => 3]),
            ]);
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
     * @return array{svg: string, caption: string, width: int, height: int}
     */
    private static function previewData(string $svg, string $caption): array
    {
        return [
            'svg' => $svg,
            'caption' => $caption,
            'width' => Panel::Width * 4,
            'height' => Panel::Height * 4,
        ];
    }
}
