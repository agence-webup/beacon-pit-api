<?php

namespace App\Filament\Resources\Contents\Pages;

use App\Models\Content;
use App\Support\Modules\ContentModuleFormState;
use App\Support\Modules\ContentModuleSync;
use App\Support\Modules\ModuleRegistry;

/**
 * Turns the module form into a persisted content via {@see ContentModuleSync}.
 */
trait SyncsContentModule
{
    /**
     * @var array{module: string, parameters: array<string, mixed>}|null
     */
    protected ?array $moduleToSync = null;

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function applyModuleFormData(array $data): array
    {
        $resolved = app(ContentModuleFormState::class)->resolve(
            is_string($data['preset'] ?? null) ? $data['preset'] : null,
            is_string($data['module'] ?? null) ? $data['module'] : null,
            is_array($data['parameters'] ?? null) ? $data['parameters'] : [],
        );

        unset($data['preset'], $data['module'], $data['parameters']);

        if ($resolved['module'] === null) {
            $this->moduleToSync = null;
            $data['settings'] = null;

            return $data;
        }

        $data['content_type'] = app(ModuleRegistry::class)->get($resolved['module'])->contentType();
        $data['settings'] = null;
        $this->moduleToSync = [
            'module' => $resolved['module'],
            'parameters' => $resolved['parameters'],
        ];

        return $data;
    }

    protected function syncResolvedModule(Content $content): void
    {
        if ($this->moduleToSync === null) {
            return;
        }

        app(ContentModuleSync::class)->sync(
            $content,
            $this->moduleToSync['module'],
            $this->moduleToSync['parameters'],
        );
    }
}
