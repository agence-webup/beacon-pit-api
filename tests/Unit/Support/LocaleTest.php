<?php

namespace Tests\Unit\Support;

use App\Support\Locale;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class LocaleTest extends TestCase
{
    #[Test]
    public function it_offers_french_english_spanish_german_and_italian(): void
    {
        $this->assertSame(['fr', 'en', 'es', 'de', 'it'], Locale::all());
    }

    #[Test]
    public function a_supported_language_is_kept(): void
    {
        $this->assertSame('de', Locale::resolve('de'));
    }

    /**
     * @return array<string, array{string|null}>
     */
    public static function unusableLocales(): array
    {
        return [
            'not chosen yet' => [null],
            'empty' => [''],
            'not offered' => ['nl'],
            'wrong case' => ['EN'],
        ];
    }

    #[Test]
    #[DataProvider('unusableLocales')]
    public function it_falls_back_to_french_for_a_language_that_is_not_offered(?string $locale): void
    {
        $this->assertSame('fr', Locale::resolve($locale));
    }

    #[Test]
    public function german_writes_dates_with_dots_and_the_other_languages_keep_the_slashes(): void
    {
        $this->assertSame('d.m.Y H:i', Locale::localizeDate('d/m/Y H:i', 'de'));
        $this->assertSame('d/m/Y H:i', Locale::localizeDate('d/m/Y H:i', 'en'));
        $this->assertSame('d/m/Y H:i', Locale::localizeDate('d/m/Y H:i', 'fr'));
    }
}
