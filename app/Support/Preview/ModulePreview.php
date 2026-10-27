<?php

namespace App\Support\Preview;

use App\Models\ContentElement;
use App\Support\Modules\ModuleElementBlueprint;
use App\Support\Modules\ModuleRegistry;
use Carbon\CarbonInterface;

/**
 * Rasterizes a module's parameters with {@see PanelPreview} before anything is stored.
 */
final class ModulePreview
{
    public function __construct(
        private ModuleRegistry $modules,
        private PanelPreview $preview,
    ) {}

    /**
     * @param  array<string, mixed>  $parameters
     */
    public function render(?string $module, array $parameters = [], ?CarbonInterface $at = null): PixelBuffer
    {
        if (! is_string($module) || ! $this->modules->has($module)) {
            return PixelBuffer::blank();
        }

        $definition = $this->modules->get($module);
        $resolved = array_replace($definition->defaultParameters(), $parameters);
        $elements = array_map(
            fn (ModuleElementBlueprint $blueprint): ContentElement => new ContentElement($blueprint->toAttributes()),
            $definition->elements($this->modules->parametersForLocale($module, $resolved, app()->getLocale())),
        );

        return $this->preview->renderModuleElements($elements, $module, $resolved, $at);
    }

    /**
     * @param  array<string, mixed>  $parameters
     */
    public function svg(?string $module, array $parameters = [], int $scale = 4, ?CarbonInterface $at = null): string
    {
        return $this->render($module, $parameters, $at)->toSvg(Panel::Width * $scale, Panel::Height * $scale);
    }
}
