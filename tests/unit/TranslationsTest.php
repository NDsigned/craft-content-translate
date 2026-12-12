<?php

namespace ndsigned\contenttranslate\tests\unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Every message the plugin shows must exist in every translation file, with the same placeholders.
 */
class TranslationsTest extends TestCase
{
    private const SRC = __DIR__ . '/../../src';

    /** @return string[] Messages found in PHP, Twig and JS sources */
    private static function sourceMessages(): array
    {
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(self::SRC));
        $messages = [];
        foreach ($files as $file) {
            if (!preg_match('/\.(php|twig|js)$/', $file->getFilename()) || str_contains($file->getPathname(), '/translations/')) {
                continue;
            }
            $code = file_get_contents($file->getPathname());
            $str = "'((?:[^'\\\\]|\\\\.)*)'";
            preg_match_all("/(?:Craft::t\(\s*'content-translate'\s*,\s*|Msg::t\(\s*|Craft\.t\(\s*'content-translate'\s*,\s*)$str/", $code, $m);
            array_push($messages, ...$m[1]);
            preg_match_all("/$str\|t\('content-translate'\)/", $code, $m);
            array_push($messages, ...$m[1]);
            if (preg_match("/registerTranslations\('content-translate',\s*\[(.*?)\]/s", $code, $block)) {
                preg_match_all("/$str/", $block[1], $m);
                array_push($messages, ...$m[1]);
            }
        }
        $messages = array_map('stripslashes', array_unique($messages));
        sort($messages);
        return $messages;
    }

    public static function languages(): array
    {
        return array_map(fn($dir) => [basename($dir)], glob(self::SRC . '/translations/*', GLOB_ONLYDIR));
    }

    public function testSourcesHaveMessages(): void
    {
        $this->assertGreaterThan(30, count(self::sourceMessages()), 'message extraction is broken');
        $this->assertNotEmpty(self::languages());
    }

    #[DataProvider('languages')]
    public function testEveryMessageIsTranslated(string $language): void
    {
        $translations = require self::SRC . "/translations/$language/content-translate.php";
        $missing = array_values(array_diff(self::sourceMessages(), array_keys($translations)));
        $this->assertSame([], $missing, "Missing in translations/$language");
    }

    #[DataProvider('languages')]
    public function testNoStaleTranslations(string $language): void
    {
        $translations = require self::SRC . "/translations/$language/content-translate.php";
        $stale = array_values(array_diff(array_keys($translations), self::sourceMessages()));
        $this->assertSame([], $stale, "No longer used, remove from translations/$language");
    }

    #[DataProvider('languages')]
    public function testPlaceholdersMatch(string $language): void
    {
        $translations = require self::SRC . "/translations/$language/content-translate.php";
        foreach ($translations as $source => $translated) {
            $this->assertSame(self::placeholders($source), self::placeholders($translated), "Placeholders differ in: $source");
            $this->assertStringNotContainsString('—', $translated, "No em-dashes: $source");
        }
    }

    private static function placeholders(string $message): array
    {
        preg_match_all('/(?<![\w=])\{(\w+)\s*[,}]/', $message, $m);
        $names = array_values(array_unique($m[1]));
        sort($names);
        return $names;
    }
}
