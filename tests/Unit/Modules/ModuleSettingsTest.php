<?php

namespace Tests\Unit\Modules;

use App\Support\Modules\ModuleSettings;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ModuleSettingsTest extends TestCase
{
    #[Test]
    public function settings_round_trip_through_the_stored_shape(): void
    {
        $settings = new ModuleSettings('datetime', ['format' => 'H:i']);

        $this->assertSame([
            'module' => 'datetime',
            'parameters' => ['format' => 'H:i'],
        ], $settings->toArray());

        $restored = ModuleSettings::fromArray($settings->toArray());

        $this->assertSame('datetime', $restored->module);
        $this->assertSame(['format' => 'H:i'], $restored->parameters);
    }

    /**
     * @param  array<string, mixed>|null  $settings
     */
    #[Test]
    #[DataProvider('unreadableSettings')]
    public function unreadable_settings_are_ignored(?array $settings): void
    {
        $this->assertNull(ModuleSettings::fromArray($settings));
    }

    /**
     * @return array<string, array{0: array<string, mixed>|null}>
     */
    public static function unreadableSettings(): array
    {
        return [
            'null' => [null],
            'missing module' => [['parameters' => []]],
            'empty module' => [['module' => '', 'parameters' => []]],
            'module is not a string' => [['module' => 1, 'parameters' => []]],
            'parameters are missing' => [['module' => 'datetime']],
            'parameters are not an array' => [['module' => 'datetime', 'parameters' => 'H:i']],
        ];
    }
}
