<?php

namespace Tests\Feature;

use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Lang;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class FrenchTranslationsTest extends TestCase
{
    #[Test]
    public function every_framework_validation_message_has_a_french_version(): void
    {
        $english = require base_path('vendor/laravel/framework/src/Illuminate/Translation/lang/en/validation.php');
        $french = require lang_path('fr/validation.php');

        $this->assertSame([], array_values(array_diff(array_keys($english), array_keys($french))));
    }

    #[Test]
    public function a_too_short_password_is_explained_in_french_not_as_a_translation_key(): void
    {
        app()->setLocale('fr');

        $message = Lang::get('validation.min.string', ['attribute' => 'mot de passe', 'min' => 12]);

        $this->assertSame('Le champ mot de passe doit contenir au moins 12 caractères.', $message);
    }

    #[Test]
    public function the_password_reset_email_and_the_filament_loading_label_are_in_french(): void
    {
        app()->setLocale('fr');

        $this->assertSame('Réinitialisez votre mot de passe', __('Reset your password'));
        $this->assertSame('Bonjour,', __('Hello!'));
        $this->assertSame('Chargement…', __('filament::components/loading-section.label'));
    }

    #[Test]
    public function every_filament_label_has_a_french_version(): void
    {
        $packages = [
            'filament' => 'support', 'filament-panels' => 'filament', 'filament-tables' => 'tables', 'filament-forms' => 'forms',
            'filament-actions' => 'actions', 'filament-schemas' => 'schemas', 'filament-notifications' => 'notifications',
            'filament-infolists' => 'infolists', 'filament-widgets' => 'widgets',
        ];
        $missing = [];

        foreach ($packages as $namespace => $directory) {
            $english = base_path("vendor/filament/{$directory}/resources/lang/en");

            foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($english, \FilesystemIterator::SKIP_DOTS)) as $file) {
                if ($file->getExtension() !== 'php') {
                    continue;
                }

                $group = substr($file->getPathname(), strlen($english) + 1, -4);

                foreach (array_keys(Arr::dot(require $file->getPathname())) as $key) {
                    if (! Lang::has("{$namespace}::{$group}.{$key}", 'fr', false)) {
                        $missing[] = "{$namespace}::{$group}.{$key}";
                    }
                }
            }
        }

        $this->assertSame([], $missing, 'Add the missing keys under lang/vendor/<namespace>/fr.');
    }
}
