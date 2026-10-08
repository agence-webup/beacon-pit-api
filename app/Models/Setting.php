<?php

namespace App\Models;

use App\Models\Concerns\Audited;
use App\Support\Settings\Settings;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * One value an administrator set from the Configuration page. Read through {@see Settings}.
 */
#[Fillable(['key', 'value'])]
class Setting extends Model
{
    use Audited;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['value' => 'json'];
    }
}
