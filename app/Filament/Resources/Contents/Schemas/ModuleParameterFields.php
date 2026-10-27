<?php

namespace App\Filament\Resources\Contents\Schemas;

use App\Filament\Pages\CompositionEditor;
use App\Filament\Resources\PixelArts\PixelArtResource;
use App\Models\Composition;
use App\Models\PixelArt;
use App\Rules\DisplayImage;
use App\Support\ContentElements\FilamentFieldType;
use App\Support\Locale;
use App\Support\Modules\Definitions\PixelArtModuleDefinition;
use App\Support\Modules\ModuleRegistry;
use App\Support\Preview\BitmapFont;
use Filament\Forms\Components\Field;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Components\ViewField;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Support\HtmlString;
use InvalidArgumentException;

/**
 * Builds the Filament controls declared by a module definition.
 */
final class ModuleParameterFields
{
    /** Shared with the composition editor, so a color reads the same everywhere. */
    public static function colorHelp(): string
    {
        return __('Format #RRGGBB ou #RRGGBBAA. Les deux derniers caractères règlent l’opacité : FF pleine, 80 à moitié, 00 éteinte.');
    }

    public function __construct(private ModuleRegistry $modules) {}

    /**
     * The controls of a module. A module declaring a `column` ('left' or 'right') on its fields gets two
     * side by side columns, in a single full-width component.
     *
     * @return list<Component>
     */
    public function componentsFor(?string $module): array
    {
        if (! is_string($module) || ! $this->modules->has($module)) {
            return [];
        }

        $definition = $this->modules->get($module);
        $rules = $definition->parameterValidationRules();

        $fields = $definition->filamentFields();
        $components = fn (array $fields): array => array_map(
            fn (array $field): Component => ($field['translatable'] ?? false)
                ? $this->translatable($field, $rules[$field['key']] ?? [])
                : $this->component($field, $rules[$field['key']] ?? []),
            $fields,
        );

        if (! array_filter($fields, fn (array $field): bool => isset($field['column']))) {
            return $components($fields);
        }

        $column = fn (string $side): Group => Group::make($components(array_values(array_filter(
            $fields,
            fn (array $field): bool => ($field['column'] ?? 'left') === $side,
        ))))->columns(1);

        return [
            Grid::make(['default' => 1, 'lg' => 2])
                ->schema([$column('left'), $column('right')])
                ->columnSpanFull(),
        ];
    }

    /**
     * A text written once per language: one tab each, the default language required and the others optional (a
     * display in a language left empty shows the default one).
     *
     * @param  array<string, mixed>  $field
     * @param  list<mixed>  $rules
     */
    private function translatable(array $field, array $rules): Component
    {
        $tabs = [];

        foreach (Locale::labels() as $locale => $label) {
            $isDefault = $locale === Locale::default();
            $localized = [...$field, 'key' => $field['key'].'.'.$locale, 'locale' => $locale, 'required' => $isDefault && ($field['required'] ?? false)];

            if (! $isDefault) {
                unset($localized['default']);
            }

            $tabs[] = Tab::make($label)->schema([
                $this->component($localized, $isDefault ? $rules : ['nullable', ...array_values(array_filter($rules, fn (mixed $rule): bool => $rule !== 'required'))]),
            ]);
        }

        return Tabs::make((string) $field['label'])->tabs($tabs)->columnSpanFull();
    }

    /**
     * @param  array<string, mixed>  $field
     * @param  list<mixed>  $rules
     */
    private function component(array $field, array $rules): Field
    {
        $name = 'parameters.'.$field['key'];

        $component = match ($field['component']) {
            FilamentFieldType::Text => TextInput::make($name),
            FilamentFieldType::Textarea => Textarea::make($name),
            FilamentFieldType::Select => Select::make($name)
                ->options($field['options'] ?? [])
                ->native(false),
            FilamentFieldType::Color => TextInput::make($name)
                ->placeholder('#FFFFFF')
                ->helperText(self::colorHelp()),
            FilamentFieldType::Number => $this->number($name, $field),
            FilamentFieldType::Toggle => Toggle::make($name),
            FilamentFieldType::Composition => $this->composition($name),
            FilamentFieldType::PixelArt => $this->pixelArt($name),
            FilamentFieldType::Rotation => ViewField::make($name)->view('filament.contents.rotation-field'),
            FilamentFieldType::File => FileUpload::make($name)
                ->disk((string) config('display.image_disk', 'local'))
                ->directory((string) config('display.image_directory', 'display-images'))
                ->image()
                ->acceptedFileTypes(['image/png', 'image/jpeg', 'image/gif', 'image/webp'])
                ->maxSize(2048)
                ->rule(new DisplayImage),
            default => throw new InvalidArgumentException("Unknown module field component [{$field['component']}]."),
        };

        $component->label((string) $field['label']);

        if (is_array($field['default'] ?? null) && $component instanceof Select) {
            $component->multiple();
        }

        // An upload holds a file while editing: the rules of the stored path would reject it.
        if ($rules !== [] && $field['component'] !== FilamentFieldType::File) {
            $component->rules($rules);
        }

        if (($field['required'] ?? false) && $field['component'] !== FilamentFieldType::Toggle) {
            $component->required();

            // A required choice cannot be emptied: no clear button.
            if ($component instanceof Select && ! $component->isMultiple()) {
                $component->selectablePlaceholder(false);
            }
        }

        if (array_key_exists('default', $field)) {
            $component->default($field['default']);
        }

        if ($field['drawn'] ?? false) {
            $helper = $field['helperText'] ?? null;
            $locale = $field['locale'] ?? null;

            $component->helperText(fn (?string $state): HtmlString|string|null => $this->withUndrawableWarning($helper, $state, $locale));
        } elseif (isset($field['helperText'])) {
            $component->helperText($field['helperText']);
        }

        if (isset($field['placeholder']) && method_exists($component, 'placeholder')) {
            $component->placeholder($field['placeholder']);
        }

        if ($component instanceof Textarea && isset($field['rows'])) {
            $component->rows((int) $field['rows']);
        }

        if (($field['columnSpan'] ?? null) === 'full') {
            $component->columnSpanFull();
        }

        if (in_array($field['component'], [FilamentFieldType::Text, FilamentFieldType::Textarea, FilamentFieldType::Number, FilamentFieldType::Color], true)) {
            $component->live(debounce: 400);
        } else {
            $component->live();
        }

        return $component;
    }

    /**
     * The helper text of a field drawn on the panel, followed by the characters typed in it that the panel cannot
     * draw, so the author knows before sending it.
     */
    private function withUndrawableWarning(?string $helper, ?string $text, ?string $locale): HtmlString|string|null
    {
        // A tab is drawn in its own language: German spells ü as ue, which the font can draw.
        $undrawable = Locale::using($locale ?? app()->getLocale(), fn (): array => app(BitmapFont::class)->undrawable((string) $text));

        if ($undrawable === []) {
            return $helper;
        }

        $warning = __('Ces caractères ne s’affichent pas sur le panneau : :characters.', ['characters' => implode(' ', $undrawable)]);

        return new HtmlString(($helper === null ? '' : e($helper).'<br>').'<span class="text-warning-600 dark:text-warning-400">'.e($warning).'</span>');
    }

    /**
     * Searchable choice among all the compositions (not limited to their creator for now), with a way
     * to the editor when the needed one does not exist yet.
     */
    private function composition(string $name): Select
    {
        $create = '<a href="'.e(CompositionEditor::getUrl()).'" class="underline">'.__('Créer une composition').'</a>';

        return Select::make($name)
            ->native(false)
            ->searchable()
            ->options(fn (): array => Composition::query()->orderBy('name')->limit(50)->pluck('name', 'id')->all())
            ->getSearchResultsUsing(fn (string $search): array => Composition::query()
                ->where('name', 'like', '%'.$search.'%')
                ->orderBy('name')
                ->limit(50)
                ->pluck('name', 'id')
                ->all())
            ->getOptionLabelUsing(fn (mixed $value): ?string => Composition::find($value)?->name)
            ->noSearchResultsMessage(new HtmlString(__('Aucune composition trouvée.').' '.$create))
            ->helperText(new HtmlString(__('Une composition manque ?').' '.$create.'.'));
    }

    /**
     * The latest drawing of the website, or one of the drawings made in the admin, with a way to the editor.
     */
    private function pixelArt(string $name): Select
    {
        $create = '<a href="'.e(PixelArtResource::getUrl('create')).'" class="underline">'.__('Dessiner un pixel art').'</a>';

        return Select::make($name)
            ->native(false)
            ->options(fn (): array => [PixelArtModuleDefinition::Latest => __('Dernier dessin du site')]
                + PixelArt::query()
                    ->where('source', PixelArt::SourceAdmin)
                    ->orderBy('name')
                    ->limit(200)
                    ->pluck('name', 'id')
                    ->all())
            ->helperText(new HtmlString(__('Un dessin manque ?').' '.$create.'.'));
    }

    /**
     * @param  array<string, mixed>  $field
     */
    private function number(string $name, array $field): TextInput
    {
        $input = TextInput::make($name)->numeric();
        $step = $field['step'] ?? null;

        if (is_numeric($step) && floor((float) $step) !== (float) $step) {
            $input->step($step);
        } else {
            $input->integer();
        }

        if (isset($field['min'])) {
            $input->minValue($field['min']);
        }

        if (isset($field['max'])) {
            $input->maxValue($field['max']);
        }

        return $input;
    }
}
