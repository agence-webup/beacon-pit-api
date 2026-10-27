<?php

namespace App\Filament\Pages;

use App\Models\Composition;
use App\Models\Content;
use App\Rules\DisplayImage;
use App\Support\Composition\CompositionRenderer;
use App\Support\Composition\DisplaySizes;
use App\Support\ContentElements\FilamentFieldType;
use App\Support\Modules\Definitions\CompositionModuleDefinition;
use App\Support\Modules\ModuleRegistry;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Validator;
use Livewire\Attributes\Url;
use Livewire\WithFileUploads;

/**
 * Drag-and-drop editor to arrange widgets freely on a canvas of any display size.
 *
 * MVP: nothing is sent to a display yet, the editor only draws and stores compositions.
 */
class CompositionEditor extends Page
{
    use WithFileUploads;

    /** Temporary holder of a picture being uploaded from the editor. */
    public mixed $imageUpload = null;

    protected static ?string $slug = 'composition';

    protected string $view = 'filament.pages.composition-editor';

    public function getTitle(): string
    {
        return __('Éditeur de composition');
    }

    /**
     * Reached from the compositions list, not from the menu.
     */
    public static function shouldRegisterNavigation(): bool
    {
        return false;
    }

    #[Url(as: 'composition')]
    public ?int $compositionId = null;

    /**
     * Preview drawn by the server, so it is identical to what the panel will show.
     *
     * @param  array<mixed>  $widgets
     */
    public function preview(array $widgets, int $width, int $height): string
    {
        return app(CompositionRenderer::class)->render($widgets, $width, $height)->toSvg();
    }

    /**
     * Pixel size framing what a module draws, to give a new module widget the right rectangle.
     *
     * @param  array<string, mixed>  $params
     * @return array{w: int, h: int, minW: int, minH: int}
     */
    public function moduleSize(string $module, array $params = []): array
    {
        return app(CompositionRenderer::class)->moduleSize($module, $params);
    }

    /**
     * Stores the picture just uploaded in {@see $imageUpload} where the image module reads its files.
     *
     * @return string|null The stored path, null when the file is not an acceptable picture.
     */
    public function storeImage(): ?string
    {
        $validator = Validator::make(
            ['image' => $this->imageUpload],
            ['image' => ['required', 'file', 'image', 'mimes:png,jpg,jpeg,gif,webp', 'max:2048', new DisplayImage]],
        );

        if ($validator->fails()) {
            $this->imageUpload = null;
            Notification::make()->title(__('Image refusée'))->body(DisplayImage::message())->danger()->send();

            return null;
        }

        $path = $this->imageUpload->store(
            (string) config('display.image_directory', 'display-images'),
            (string) config('display.image_disk', 'local'),
        );
        $this->imageUpload = null;

        return $path === false ? null : $path;
    }

    /**
     * @param  array<mixed>  $widgets
     * @return int The id of the stored composition.
     */
    public function save(?int $id, string $name, int $width, int $height, array $widgets): int
    {
        $attributes = [
            'name' => trim($name) !== '' ? mb_substr(trim($name), 0, 100) : __('Sans titre'),
            'ref_width' => max(1, min(256, $width)),
            'ref_height' => max(1, min(256, $height)),
            'widgets' => app(CompositionRenderer::class)->normalize($widgets),
        ];

        $composition = $id !== null ? $this->ownCompositions()->findOrFail($id) : null;

        if ($composition === null) {
            $composition = Composition::create($attributes + ['user_id' => auth()->id()]);
        } else {
            $composition->update($attributes);
        }

        // The header actions (delete) now know which composition is open.
        $this->compositionId = $composition->id;

        Notification::make()->title(__('Composition enregistrée'))->success()->send();

        return $composition->id;
    }

    public function deleteAction(): Action
    {
        return Action::make('delete')
            ->label(__('Supprimer'))
            ->color('danger')
            ->requiresConfirmation()
            ->modalHeading(__('Supprimer cette composition ?'))
            ->modalDescription(fn (): string => $this->deletionWarning())
            ->modalSubmitActionLabel(__('Supprimer'))
            ->visible(fn (): bool => $this->currentComposition() !== null)
            ->action(function (): void {
                $this->ownCompositions()->findOrFail($this->compositionId)->delete();

                Notification::make()->title(__('Composition supprimée'))->success()->send();

                $this->redirect(static::getUrl());
            });
    }

    /**
     * @return array<Action>
     */
    protected function getHeaderActions(): array
    {
        return [
            $this->deleteAction(),
        ];
    }

    /**
     * What happens to the contents built from the composition: they keep their last elements, nothing more.
     */
    private function deletionWarning(): string
    {
        $composition = $this->currentComposition();
        $names = $composition === null ? [] : $this->contentNamesUsing($composition);

        if ($names === []) {
            return __('Aucun contenu ne l’utilise. Cette action est définitive.');
        }

        $list = implode(', ', $names);

        if (count($names) === 1) {
            return __(':count contenu utilise cette composition : :list. Il garde son dernier affichage, mais ne suivra plus vos modifications et deviendra vide s’il est modifié. Cette action est définitive.', ['count' => 1, 'list' => $list]);
        }

        return __(':count contenus utilisent cette composition : :list. Ils gardent leur dernier affichage, mais ne suivront plus vos modifications et deviendront vides s’ils sont modifiés. Cette action est définitive.', ['count' => count($names), 'list' => $list]);
    }

    /**
     * @return list<string>
     */
    private function contentNamesUsing(Composition $composition): array
    {
        return Content::query()
            ->where('settings->module', CompositionModuleDefinition::Key)
            ->orderBy('name')
            ->get()
            ->filter(fn (Content $content): bool => (int) ($content->moduleSettings()?->parameters['composition_id'] ?? 0) === $composition->id)
            ->pluck('name')
            ->values()
            ->all();
    }

    private function currentComposition(): ?Composition
    {
        return $this->compositionId !== null ? $this->ownCompositions()->find($this->compositionId) : null;
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        $current = $this->currentComposition();
        $sizes = app(DisplaySizes::class)->available();

        return [
            'editorState' => [
                'id' => $current?->id,
                'name' => $current->name ?? __('Nouvelle composition'),
                'refWidth' => $current->ref_width ?? 64,
                'refHeight' => $current->ref_height ?? 32,
                'widgets' => $current->widgets ?? [],
                'sizes' => $sizes,
                'modules' => $this->moduleChoices(),
            ],
        ];
    }

    /**
     * Modules a widget can show, with the settings the editor lets the user change.
     *
     * @return list<array{key: string, label: string, defaults: array<string, mixed>, fields: list<array<string, mixed>>}>
     */
    private function moduleChoices(): array
    {
        $registry = app(ModuleRegistry::class);
        $editable = [
            FilamentFieldType::Text,
            FilamentFieldType::Textarea,
            FilamentFieldType::Select,
            FilamentFieldType::Color,
            FilamentFieldType::Number,
            FilamentFieldType::Toggle,
            FilamentFieldType::File,
            FilamentFieldType::Rotation,
        ];
        $choices = [];

        foreach ($registry->all() as $definition) {
            if ($definition->key() === CompositionModuleDefinition::Key) {
                continue;
            }

            $choices[] = [
                'key' => $definition->key(),
                'label' => $definition->label(),
                'defaults' => (object) $definition->defaultParameters(),
                'fields' => array_values(array_filter(
                    $definition->filamentFields(),
                    fn (array $field): bool => in_array($field['component'], $editable, true),
                )),
            ];
        }

        return $choices;
    }

    private function ownCompositions(): Builder
    {
        return Composition::query()->where('user_id', auth()->id());
    }
}
