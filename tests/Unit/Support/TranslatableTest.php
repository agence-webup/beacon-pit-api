<?php

namespace Tests\Unit\Support;

use App\Support\Translatable;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class TranslatableTest extends TestCase
{
    #[Test]
    public function a_plain_text_is_the_same_in_every_language(): void
    {
        $this->assertSame('BONJOUR', Translatable::resolve('BONJOUR', 'en'));
    }

    #[Test]
    public function it_shows_the_text_of_the_language_asked(): void
    {
        $this->assertSame('HELLO', Translatable::resolve(['fr' => 'BONJOUR', 'en' => 'HELLO'], 'en'));
    }

    #[Test]
    public function it_falls_back_to_french_when_the_language_was_not_written(): void
    {
        $this->assertSame('BONJOUR', Translatable::resolve(['fr' => 'BONJOUR', 'en' => 'HELLO'], 'de'));
    }

    #[Test]
    public function it_falls_back_to_french_when_the_language_was_left_blank(): void
    {
        $this->assertSame('BONJOUR', Translatable::resolve(['fr' => 'BONJOUR', 'en' => '  '], 'en'));
    }

    #[Test]
    public function it_shows_the_first_text_written_when_there_is_no_french(): void
    {
        $this->assertSame('HOLA', Translatable::resolve(['es' => 'HOLA'], 'de'));
    }

    #[Test]
    public function nothing_written_gives_an_empty_text(): void
    {
        $this->assertSame('', Translatable::resolve(null, 'en'));
        $this->assertSame('', Translatable::resolve([], 'en'));
    }

    #[Test]
    public function a_text_written_only_in_french_is_stored_as_a_plain_string(): void
    {
        $this->assertSame('BONJOUR', Translatable::normalize(['fr' => 'BONJOUR', 'en' => '', 'de' => null]));
    }

    #[Test]
    public function the_texts_written_are_kept_and_the_blank_ones_dropped(): void
    {
        $this->assertSame(
            ['fr' => 'BONJOUR', 'es' => 'HOLA'],
            Translatable::normalize(['fr' => 'BONJOUR', 'en' => '', 'es' => 'HOLA']),
        );
    }

    #[Test]
    public function a_language_that_is_not_offered_is_dropped(): void
    {
        $this->assertSame('BONJOUR', Translatable::normalize(['fr' => 'BONJOUR', 'nl' => 'HALLO']));
    }

    #[Test]
    public function the_form_gets_one_entry_per_language_written(): void
    {
        $this->assertSame(['fr' => 'BONJOUR'], Translatable::forForm('BONJOUR'));
        $this->assertSame(['fr' => 'BONJOUR', 'en' => 'HELLO'], Translatable::forForm(['fr' => 'BONJOUR', 'en' => 'HELLO', 'de' => '']));
    }
}
