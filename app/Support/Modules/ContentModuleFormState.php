<?php

namespace App\Support\Modules;

use App\Models\Composition;
use App\Models\PixelArt;
use App\Rules\DisplayImage;
use App\Support\ContentElements\FilamentFieldType;
use App\Support\Modules\Definitions\CompositionModuleDefinition;
use App\Support\Preview\ModulePreview;
use App\Support\Preview\Panel;
use App\Support\Translatable;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

/**
 * Resolves the module form into the parameters {@see ContentModuleSync} already understands.
 */
final class ContentModuleFormState
{
    public const Custom = 'custom';

    public const Free = 'free';

    /**
     * Les modules personnalisés et les éléments libres restent dans le code,
     * mais ne sont plus proposés : seuls les modèles préfabriqués le sont.
     */
    public const OffersCustomModules = false;

    public const OffersFreeElements = false;

    public function __construct(
        private ModuleRegistry $modules,
        private ModulePresetRegistry $presets,
        private ModulePreview $preview,
    ) {}

    /**
     * @param  array<string, mixed>  $parameters
     * @return array{module: string|null, parameters: array<string, mixed>}
     */
    public function resolve(?string $preset, ?string $module, array $parameters): array
    {
        $parameters = array_filter(
            $parameters,
            fn (mixed $value): bool => $value !== null,
        );

        if ($preset === self::Free) {
            return [
                'module' => null,
                'parameters' => [],
            ];
        }

        $moduleKey = null;
        $presetParameters = [];

        if (is_string($preset) && $this->presets->has($preset)) {
            $chosen = $this->presets->get($preset);
            $moduleKey = $chosen->module;
            $presetParameters = $chosen->parameters;
        } elseif ($preset === self::Custom && is_string($module) && $this->modules->has($module)) {
            $moduleKey = $module;
        }

        if ($moduleKey === null) {
            return [
                'module' => null,
                'parameters' => [],
            ];
        }

        $allowed = array_flip(array_keys($this->modules->parameterValidationRulesFor($moduleKey)));
        $parameters = $this->storedFilePaths($moduleKey, $parameters);

        return [
            'module' => $moduleKey,
            'parameters' => array_replace(
                $this->modules->defaultParametersFor($moduleKey),
                array_intersect_key($presetParameters, $allowed),
                array_intersect_key($parameters, $allowed),
            ),
        ];
    }

    /**
     * An upload field holds `[id => path]` for a stored file, or a temporary upload not stored yet:
     * keep only the path of a stored file, which is what the module saves and renders.
     *
     * @param  array<string, mixed>  $parameters
     * @return array<string, mixed>
     */
    private function storedFilePaths(string $module, array $parameters): array
    {
        foreach ($this->modules->get($module)->filamentFields() as $field) {
            $key = $field['key'];

            if (($field['component'] ?? null) !== FilamentFieldType::File || ! is_array($parameters[$key] ?? null)) {
                continue;
            }

            $path = collect($parameters[$key])->first(fn (mixed $value): bool => is_string($value) && $value !== '')
                ?? $this->previewCopy(collect($parameters[$key])->first(fn (mixed $value): bool => $value instanceof TemporaryUploadedFile));

            if ($path === null) {
                unset($parameters[$key]);
            } else {
                $parameters[$key] = $path;
            }
        }

        return $parameters;
    }

    /**
     * A file just uploaded is not stored until the form is saved: copy it (once, the name is derived from
     * the upload) next to the stored images so that the preview can render it right away.
     */
    private function previewCopy(?TemporaryUploadedFile $file): ?string
    {
        // The preview is drawn before the form is validated: never copy (nor later decode) what is not an acceptable picture.
        if ($file === null || ! DisplayImage::accepts($file)) {
            return null;
        }

        $disk = Storage::disk((string) config('display.image_disk', 'local'));
        $path = trim((string) config('display.image_directory', 'display-images'), '/')
            .'/previews/'.sha1($file->getFilename()).'.'.($file->guessExtension() ?: 'png');

        if (! $disk->exists($path)) {
            $contents = $file->get();

            if ($contents === false || $contents === '' || $contents === null) {
                return null;
            }

            $disk->put($path, $contents);
        }

        return $path;
    }

    /**
     * The parameters as the form holds them: a text written once per language is one entry per language, which is
     * what its tabs edit.
     *
     * @param  array<string, mixed>  $parameters
     * @return array<string, mixed>
     */
    public function forForm(?string $module, array $parameters): array
    {
        if ($module === null || ! $this->modules->has($module)) {
            return $parameters;
        }

        foreach ($this->modules->translatableParametersFor($module) as $parameter) {
            if (array_key_exists($parameter, $parameters)) {
                $parameters[$parameter] = Translatable::forForm($parameters[$parameter]);
            }
        }

        return $parameters;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function fill(array $data): array
    {
        $settings = ModuleSettings::fromArray(is_array($data['settings'] ?? null) ? $data['settings'] : null);

        if ($settings === null || ! $this->modules->has($settings->module)) {
            $data['preset'] = self::Free;
            $data['module'] = null;
            $data['parameters'] = [];

            return $data;
        }

        $preset = $this->matchingPresetKey($settings);

        if ($preset !== null) {
            $data['preset'] = $preset;
            $data['module'] = $settings->module;
            $data['parameters'] = $this->forForm($settings->module, $settings->parameters);

            return $data;
        }

        if (self::OffersCustomModules) {
            $data['preset'] = self::Custom;
            $data['module'] = $settings->module;
            $data['parameters'] = $this->forForm($settings->module, $settings->parameters);

            return $data;
        }

        $data['preset'] = self::Free;
        $data['module'] = null;
        $data['parameters'] = [];

        return $data;
    }

    private function matchingPresetKey(ModuleSettings $settings): ?string
    {
        $match = null;
        $specificity = -1;

        foreach ($this->presets->all() as $preset) {
            if ($preset->module !== $settings->module) {
                continue;
            }

            foreach ($preset->parameters as $key => $value) {
                if (($settings->parameters[$key] ?? null) !== $value) {
                    continue 2;
                }
            }

            if (count($preset->parameters) <= $specificity) {
                continue;
            }

            $specificity = count($preset->parameters);
            $match = $preset->key;
        }

        return $match;
    }

    /**
     * @return list<string>
     */
    public function choiceKeys(): array
    {
        return array_map(
            fn (array $choice): string => $choice['key'],
            $this->choices(),
        );
    }

    /**
     * @return list<array{key: string, label: string, description: string, svg: string|null}>
     */
    public function choices(): array
    {
        $choices = [];

        foreach ($this->presets->all() as $preset) {
            $resolved = $this->resolve($preset->key, null, []);

            $choices[] = [
                'key' => $preset->key,
                'label' => $preset->label,
                'description' => $preset->description,
                'svg' => $this->choiceSvg($resolved['module'], $resolved['parameters']),
            ];
        }

        if (self::OffersCustomModules) {
            $choices[] = [
                'key' => self::Custom,
                'label' => __('Personnaliser un module'),
                'description' => __('Choisir un module et régler ses paramètres.'),
                'svg' => null,
            ];
        }

        if (self::OffersFreeElements) {
            $choices[] = [
                'key' => self::Free,
                'label' => __('Éléments libres'),
                'description' => __('Composer le contenu avec les éléments graphiques, après l’enregistrement.'),
                'svg' => null,
            ];
        }

        return $choices;
    }

    /**
     * The thumbnail of a choice. A composition shows the latest one drawn, and a module with nothing to show
     * yet (no drawing received, no composition) says so instead of a black panel. The panel itself is unchanged.
     *
     * @param  array<string, mixed>  $parameters
     */
    private function choiceSvg(?string $module, array $parameters): string
    {
        if ($module === CompositionModuleDefinition::Key && empty($parameters['composition_id'])) {
            $parameters['composition_id'] = Composition::query()->latest('updated_at')->value('id');
        }

        $buffer = $this->preview->render($module, $parameters);

        if ($module !== null && $buffer->litPixels() === []) {
            $buffer = $this->preview->render('text', [
                'message' => match ($module) {
                    CompositionModuleDefinition::Key => 'AUCUNE COMPO',
                    'pixel-art' => 'AUCUN DESSIN',
                    default => 'VIDE',
                },
                'color' => '#808080',
            ]);
        }

        return $buffer->toSvg(Panel::Width * 2, Panel::Height * 2);
    }

    /**
     * @param  array<string, mixed>  $parameters
     * @return list<string>
     */
    public function parameterLines(string $module, array $parameters): array
    {
        if (! $this->modules->has($module)) {
            return [];
        }

        $definition = $this->modules->get($module);
        $resolved = array_replace($definition->defaultParameters(), $parameters);
        $lines = [];

        foreach ($definition->filamentFields() as $field) {
            $lines[] = $field['label'].' : '.$this->displayValue($resolved[$field['key']] ?? null, $field);
        }

        return $lines;
    }

    /**
     * @param  array<string, mixed>  $parameters
     */
    public function describe(string $module, array $parameters): string
    {
        return implode(' · ', $this->parameterLines($module, $parameters));
    }

    /**
     * @param  array<string, mixed>  $field
     */
    private function displayValue(mixed $value, array $field): string
    {
        if (is_bool($value)) {
            return $value ? __('Oui') : __('Non');
        }

        if (($field['component'] ?? null) === FilamentFieldType::Composition) {
            return is_numeric($value) ? (Composition::find((int) $value)?->name ?? '—') : '—';
        }

        if (($field['component'] ?? null) === FilamentFieldType::PixelArt) {
            return is_numeric($value) ? (PixelArt::find((int) $value)?->name ?? '—') : __('Dernier dessin du site');
        }

        if (($field['translatable'] ?? false) && is_array($value)) {
            return collect(Translatable::forForm($value))
                ->map(fn (string $text, string $locale): string => strtoupper($locale).' '.$text)
                ->implode(' / ');
        }

        $options = is_array($field['options'] ?? null) ? $field['options'] : [];

        if (is_array($value)) {
            $labels = array_map(
                fn (mixed $item): string => is_string($item) ? (string) ($options[$item] ?? $item) : '',
                $value,
            );

            return implode(', ', array_filter($labels, fn (string $label): bool => $label !== ''));
        }

        if (is_string($value) && isset($options[$value])) {
            return (string) $options[$value];
        }

        if (is_scalar($value)) {
            return (string) $value;
        }

        return '—';
    }
}
