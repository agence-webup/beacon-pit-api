<?php

namespace Tests\Unit\Modules;

use App\Support\ContentElementType;
use App\Support\Modules\ModuleElementBlueprint;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ModuleElementBlueprintTest extends TestCase
{
    #[Test]
    public function blueprint_exposes_content_element_attributes(): void
    {
        $blueprint = new ModuleElementBlueprint(
            elementType: ContentElementType::Text,
            positionX: 0,
            positionY: 8,
            width: 64,
            height: 8,
            color: '#FFFFFF',
            data: ['text' => 'Salon'],
            sortOrder: 1,
        );

        $this->assertSame([
            'element_type' => ContentElementType::Text,
            'position_x' => 0,
            'position_y' => 8,
            'width' => 64,
            'height' => 8,
            'color' => '#FFFFFF',
            'data' => ['text' => 'Salon'],
            'sort_order' => 1,
        ], $blueprint->toAttributes());
    }

    #[Test]
    public function blueprint_rejects_an_empty_element_type(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('non-empty element type');

        new ModuleElementBlueprint(
            elementType: '',
            positionX: 0,
            positionY: 0,
            width: 8,
            height: 8,
        );
    }

    #[Test]
    public function blueprint_rejects_a_negative_position(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Element position must be zero or positive.');

        new ModuleElementBlueprint(
            elementType: ContentElementType::Text,
            positionX: -1,
            positionY: 0,
            width: 8,
            height: 8,
        );
    }

    #[Test]
    public function blueprint_rejects_a_size_below_one(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Element size must be at least 1.');

        new ModuleElementBlueprint(
            elementType: ContentElementType::Text,
            positionX: 0,
            positionY: 0,
            width: 0,
            height: 8,
        );
    }

    #[Test]
    public function blueprint_rejects_a_negative_sort_order(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Element sort order must be zero or positive.');

        new ModuleElementBlueprint(
            elementType: ContentElementType::Text,
            positionX: 0,
            positionY: 0,
            width: 8,
            height: 8,
            sortOrder: -1,
        );
    }
}
