<?php

namespace ndsigned\contenttranslate\tests\unit;

use ndsigned\contenttranslate\providers\DeepLProvider;
use ndsigned\contenttranslate\support\Msg;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use yii\base\UserException;

final class SecurityTest extends TestCase
{
    public static function keys(): array
    {
        return [
            'free key' => ['279a2e9d-83b3-c416-7e2d-f721593e42a0:fx', true],
            'pro key' => ['279A2E9D-83B3-C416-7E2D-F721593E42A0', true],
            'empty' => ['', false],
            'database password' => ['s3cret-password', false],
            'security key' => ['wHQ3-x9kTq1Zp7rN2sVb8uYc5dLf0gJm', false],
            'key with extra text' => ['279a2e9d-83b3-c416-7e2d-f721593e42a0:fx extra', false],
            'wrong suffix' => ['279a2e9d-83b3-c416-7e2d-f721593e42a0:xx', false],
        ];
    }

    #[DataProvider('keys')]
    public function testOnlyDeepLShapedKeysAreSent(string $key, bool $expected): void
    {
        self::assertSame($expected, DeepLProvider::looksLikeKey($key));
    }

    public function testUserExceptionMessagesAreShown(): void
    {
        self::assertSame('DeepL rejected the API key.', Msg::forUser(new UserException('DeepL rejected the API key.')));
    }

    public function testInternalErrorsAreHidden(): void
    {
        $message = Msg::forUser(new \RuntimeException('SQLSTATE[42S02]: Base table not found: craft_secret_table'));
        self::assertSame('Translation failed.', $message);
        self::assertStringNotContainsString('SQLSTATE', $message);
    }
}
