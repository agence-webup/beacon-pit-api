<?php

namespace App\Support\Modules;

use App\Models\ContentElement;
use InvalidArgumentException;

/**
 * Graphical element a module wants persisted as a {@see ContentElement}.
 */
final readonly class ModuleElementBlueprint
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function __construct(
        public string $elementType,
        public int $positionX,
        public int $positionY,
        public int $width,
        public int $height,
        public ?string $color = null,
        public array $data = [],
        public int $sortOrder = 0,
    ) {
        if ($this->elementType === '') {
            throw new InvalidArgumentException('An element blueprint must declare a non-empty element type.');
        }

        if ($this->positionX < 0 || $this->positionY < 0) {
            throw new InvalidArgumentException('Element position must be zero or positive.');
        }

        if ($this->width < 1 || $this->height < 1) {
            throw new InvalidArgumentException('Element size must be at least 1.');
        }

        if ($this->sortOrder < 0) {
            throw new InvalidArgumentException('Element sort order must be zero or positive.');
        }
    }

    /**
     * @return array{
     *     element_type: string,
     *     position_x: int,
     *     position_y: int,
     *     width: int,
     *     height: int,
     *     color: string|null,
     *     data: array<string, mixed>,
     *     sort_order: int,
     * }
     */
    public function toAttributes(): array
    {
        return [
            'element_type' => $this->elementType,
            'position_x' => $this->positionX,
            'position_y' => $this->positionY,
            'width' => $this->width,
            'height' => $this->height,
            'color' => $this->color,
            'data' => $this->data,
            'sort_order' => $this->sortOrder,
        ];
    }
}
