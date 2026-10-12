<?php

namespace Tests;

use App\Support\Settings\Settings;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // The admin theme is a Vite asset: the pages render without a built manifest.
        $this->withoutVite();

        // Settings are remembered for a few seconds: never carry them from one test to the next.
        Settings::forget();
    }
}
