<?php

namespace App\Support\ContentElements\Definitions;

use App\Support\ContentElements\Concerns\ValidatesElementData;
use App\Support\ContentElements\Contracts\ContentElementDefinition;
use App\Support\ContentElementType;

abstract class AbstractContentElementDefinition implements ContentElementDefinition
{
    use ValidatesElementData;

    abstract public function type(): string;

    public function label(): string
    {
        return ContentElementType::label($this->type());
    }
}
