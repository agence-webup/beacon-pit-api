<?php

namespace App\Models;

use Database\Factories\ContentElementFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'content_id',
    'element_type',
    'position_x',
    'position_y',
    'width',
    'height',
    'color',
    'data',
    'sort_order',
])]
class ContentElement extends Model
{
    /** @use HasFactory<ContentElementFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'position_x' => 'integer',
            'position_y' => 'integer',
            'width' => 'integer',
            'height' => 'integer',
            'sort_order' => 'integer',
            'data' => 'array',
        ];
    }

    public function content(): BelongsTo
    {
        return $this->belongsTo(Content::class);
    }

    public function positionLabel(): string
    {
        return "({$this->position_x}, {$this->position_y})";
    }

    public function sizeLabel(): string
    {
        return "{$this->width} × {$this->height}";
    }
}
