<?php

namespace App\Support\Composition;

use App\Models\Composition;
use App\Models\Content;
use App\Support\Modules\ContentModuleSync;
use App\Support\Modules\Definitions\CompositionModuleDefinition;

/**
 * A content built from a composition stores the elements it had when it was saved:
 * when the composition changes, they are generated again so the panels follow.
 */
final class CompositionContentSync
{
    public function __construct(private ContentModuleSync $sync) {}

    public function compositionSaved(Composition $composition): void
    {
        $contents = Content::query()->where('settings->module', CompositionModuleDefinition::Key)->get();

        foreach ($contents as $content) {
            $settings = $content->moduleSettings();

            if ($settings === null || (int) ($settings->parameters['composition_id'] ?? 0) !== $composition->id) {
                continue;
            }

            $this->sync->sync($content, CompositionModuleDefinition::Key, $settings->parameters);
        }
    }
}
