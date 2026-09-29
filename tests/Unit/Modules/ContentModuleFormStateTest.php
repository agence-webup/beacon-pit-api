<?php

namespace Tests\Unit\Modules;

use App\Support\Modules\ContentModuleFormState;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ContentModuleFormStateTest extends TestCase
{
    #[Test]
    public function preset_parameters_stay_when_the_form_sets_another_allowed_value(): void
    {
        $resolved = app(ContentModuleFormState::class)->resolve('clock', null, [
            'color' => '#FF0000',
            'city' => 'TROYES',
        ]);

        $this->assertSame('datetime', $resolved['module']);
        $this->assertSame('time', $resolved['parameters']['display']);
        $this->assertSame('#FF0000', $resolved['parameters']['color']);
        $this->assertArrayNotHasKey('city', $resolved['parameters']);
    }

    #[Test]
    public function null_parameter_keeps_the_module_default(): void
    {
        $resolved = app(ContentModuleFormState::class)->resolve('datetime', null, [
            'color' => null,
        ]);

        $this->assertSame('#FFFFFF', $resolved['parameters']['color']);
    }

    #[Test]
    public function free_choice_clears_the_module(): void
    {
        $resolved = app(ContentModuleFormState::class)->resolve(ContentModuleFormState::Free, 'weather', [
            'city' => 'TROYES',
        ]);

        $this->assertNull($resolved['module']);
        $this->assertSame([], $resolved['parameters']);
    }
}
