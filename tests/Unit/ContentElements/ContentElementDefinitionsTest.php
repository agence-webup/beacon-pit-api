<?php

namespace Tests\Unit\ContentElements;

use App\Support\ContentElements\Definitions\GroupElementDefinition;
use App\Support\ContentElements\Definitions\IconElementDefinition;
use App\Support\ContentElements\Definitions\ImageElementDefinition;
use App\Support\ContentElements\Definitions\LineElementDefinition;
use App\Support\ContentElements\Definitions\PixelElementDefinition;
use App\Support\ContentElements\Definitions\RectangleElementDefinition;
use App\Support\ContentElements\Definitions\TextElementDefinition;
use App\Support\ContentElementType;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ContentElementDefinitionsTest extends TestCase
{
    #[Test]
    public function text_definition_declares_expected_data_keys(): void
    {
        $definition = new TextElementDefinition;

        $this->assertSame(ContentElementType::Text, $definition->type());
        $this->assertSame(
            ['text', 'source', 'format', 'font', 'size', 'align', 'color'],
            array_keys($definition->defaultData()),
        );
    }

    #[Test]
    public function icon_definition_declares_expected_data_keys(): void
    {
        $definition = new IconElementDefinition;

        $this->assertSame(
            ['icon', 'size', 'color'],
            array_keys($definition->defaultData()),
        );
    }

    #[Test]
    public function image_definition_declares_expected_data_keys(): void
    {
        $definition = new ImageElementDefinition;

        $this->assertSame(
            ['source', 'path', 'url', 'fit', 'rotation', 'opacity'],
            array_keys($definition->defaultData()),
        );
    }

    #[Test]
    public function rectangle_definition_declares_expected_data_keys(): void
    {
        $definition = new RectangleElementDefinition;

        $this->assertSame(
            ['color', 'filled', 'thickness'],
            array_keys($definition->defaultData()),
        );
    }

    #[Test]
    public function line_definition_declares_expected_data_keys(): void
    {
        $definition = new LineElementDefinition;

        $this->assertSame(
            ['color', 'thickness'],
            array_keys($definition->defaultData()),
        );
    }

    #[Test]
    public function pixel_definition_declares_expected_data_keys(): void
    {
        $definition = new PixelElementDefinition;

        $this->assertSame(
            ['color'],
            array_keys($definition->defaultData()),
        );
    }

    #[Test]
    public function group_definition_declares_children_collection(): void
    {
        $definition = new GroupElementDefinition;

        $this->assertSame(['children' => []], $definition->defaultData());
    }
}
