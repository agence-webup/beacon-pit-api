<?php

use App\Models\Content;
use App\Support\ContentType;
use App\Support\Modules\ContentModuleSync;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    // The weather module no longer has a UV index: a content that still stores the option could not be saved again
    // ("Unexpected module parameter"), and its UV line would stay blank. Each one is generated again without it.
    public function up(): void
    {
        $sync = app(ContentModuleSync::class);

        Content::query()
            ->where('content_type', ContentType::Weather)
            ->get()
            ->each(function (Content $content) use ($sync): void {
                $settings = $content->moduleSettings();

                if ($settings === null || ! array_key_exists('show_uv', $settings->parameters)) {
                    return;
                }

                $sync->sync($content, $settings->module, array_diff_key($settings->parameters, ['show_uv' => true]));
            });
    }

    public function down(): void
    {
        // The removed option cannot come back.
    }
};
