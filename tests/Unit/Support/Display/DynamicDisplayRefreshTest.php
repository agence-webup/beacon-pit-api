<?php

namespace Tests\Unit\Support\Display;

use App\Models\Content;
use App\Support\ContentType;
use App\Support\Display\DynamicDisplayRefresh;
use App\Support\Modules\ContentModuleSync;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class DynamicDisplayRefreshTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function datetime_with_time_or_both_refreshes_every_second(): void
    {
        $refresh = app(DynamicDisplayRefresh::class);

        $time = $this->syncDatetime(['display' => 'time']);
        $both = $this->syncDatetime(['display' => 'both']);

        $this->assertSame(1, $refresh->intervalSeconds($time));
        $this->assertSame(1, $refresh->intervalSeconds($both));
    }

    #[Test]
    public function datetime_with_date_only_and_static_text_do_not_refresh(): void
    {
        $refresh = app(DynamicDisplayRefresh::class);

        $date = $this->syncDatetime(['display' => 'date']);
        $text = Content::factory()->create(['content_type' => ContentType::Drawing]);
        app(ContentModuleSync::class)->sync($text, 'text', ['message' => 'BONJOUR']);

        $this->assertNull($refresh->intervalSeconds($date));
        $this->assertNull($refresh->intervalSeconds($text));
    }

    /**
     * @param  array<string, mixed>  $parameters
     */
    private function syncDatetime(array $parameters): Content
    {
        $content = Content::factory()->create();

        return app(ContentModuleSync::class)->sync($content, ContentType::Datetime, $parameters);
    }
}
