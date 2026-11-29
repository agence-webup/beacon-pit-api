<?php

namespace Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Every text of the admin is written in French and used as its own translation key: a language that lacks one would
 * show French in the middle of its screens.
 */
class TranslationCoverageTest extends TestCase
{
    /**
     * @return array<string, array{string}>
     */
    public static function translatedLocales(): array
    {
        return ['English' => ['en'], 'Spanish' => ['es'], 'German' => ['de'], 'Italian' => ['it']];
    }

    #[Test]
    #[DataProvider('translatedLocales')]
    public function every_text_of_the_application_is_translated(string $locale): void
    {
        $translations = json_decode((string) file_get_contents(dirname(__DIR__, 2)."/lang/{$locale}.json"), true, flags: JSON_THROW_ON_ERROR);

        $missing = array_values(array_filter(
            self::keysUsedByTheApplication(),
            fn (string $key): bool => ! array_key_exists($key, $translations) || trim((string) $translations[$key]) === '',
        ));

        $this->assertSame([], $missing, "Texts without a {$locale} translation");
    }

    #[Test]
    #[DataProvider('translatedLocales')]
    public function a_translation_keeps_the_placeholders_of_its_text(string $locale): void
    {
        $translations = json_decode((string) file_get_contents(dirname(__DIR__, 2)."/lang/{$locale}.json"), true, flags: JSON_THROW_ON_ERROR);

        $broken = [];

        foreach (self::keysUsedByTheApplication() as $key) {
            $expected = self::placeholders($key);
            $actual = self::placeholders((string) ($translations[$key] ?? ''));

            if ($expected !== $actual) {
                $broken[] = $key;
            }
        }

        $this->assertSame([], $broken, "Translations that lost or changed a placeholder in {$locale}");
    }

    /**
     * @return list<string>
     */
    private static function placeholders(string $text): array
    {
        preg_match_all('/:[a-z_]+/', $text, $matches);
        sort($matches[0]);

        return $matches[0];
    }

    /**
     * @return list<string> The French texts passed to `__()` or `trans_choice()` as a literal.
     */
    private static function keysUsedByTheApplication(): array
    {
        $root = dirname(__DIR__, 2);
        $keys = [];

        foreach (['app', 'resources/views'] as $directory) {
            $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator("{$root}/{$directory}", \FilesystemIterator::SKIP_DOTS));

            foreach ($files as $file) {
                if (! str_ends_with($file->getFilename(), '.php')) {
                    continue;
                }

                preg_match_all("/(?:__|trans_choice)\(\s*'((?:[^'\\\\]|\\\\.)*)'/", (string) file_get_contents($file->getPathname()), $matches);

                foreach ($matches[1] as $key) {
                    $key = str_replace(["\\'", '\\\\'], ["'", '\\'], $key);

                    // `weather.conditions.RAIN` and the like are keys of the lang/*.php files, not French texts.
                    if (! preg_match('/^[a-z_]+(\.[A-Za-z_*]+)+$/', $key)) {
                        $keys[$key] = $key;
                    }
                }
            }
        }

        return array_values($keys);
    }
}
