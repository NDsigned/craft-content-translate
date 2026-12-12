<?php

namespace ndsigned\contenttranslate\support;

use Craft;
use yii\base\UserException;

/**
 * Translates a plugin message into the control panel language. Falls back to the English source text (with
 * placeholders filled in) when no Craft app is running, as in unit tests.
 */
final class Msg
{
    public const CATEGORY = 'content-translate';

    public static function t(string $message, array $params = []): string
    {
        // Craft::$app is typed non-null, but it is null when no app is running (unit tests)
        // @phpstan-ignore-next-line isset.property
        if (class_exists(Craft::class, false) && isset(Craft::$app)) {
            return Craft::t(self::CATEGORY, $message, $params);
        }
        return strtr($message, array_combine(array_map(fn($k) => '{' . $k . '}', array_keys($params)), array_map('strval', $params)));
    }

    /**
     * The message to show the user for a failure. Only UserException messages are written for users; anything
     * else (database errors, bugs) gets a general message, so internal details never reach the browser.
     */
    public static function forUser(\Throwable $e): string
    {
        return $e instanceof UserException ? $e->getMessage() : self::t('Translation failed.');
    }
}
