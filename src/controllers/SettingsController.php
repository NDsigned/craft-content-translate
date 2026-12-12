<?php

namespace ndsigned\contenttranslate\controllers;

use Craft;
use craft\helpers\App;
use craft\web\Controller;
use ndsigned\contenttranslate\providers\DeepLProvider;
use ndsigned\contenttranslate\support\Msg;
use yii\web\Response;

/**
 * Settings screen helpers.
 */
class SettingsController extends Controller
{
    /**
     * Checks a DeepL key (as typed in the settings form, env var references allowed) and reports usage.
     */
    public function actionTestKey(): Response
    {
        $this->requireCpRequest();
        $this->requirePostRequest();
        $this->requireAcceptsJson();
        $this->requireAdmin(false);

        $raw = trim((string)$this->request->getBodyParam('apiKey', ''));
        $key = trim((string)App::parseEnv($raw));
        if ($key === '' || str_starts_with($key, '$')) {
            return $this->asFailure($raw !== '' && str_starts_with($raw, '$')
                ? Craft::t('content-translate', 'The environment variable {name} is not set.', ['name' => $raw])
                : Craft::t('content-translate', 'Enter a key first.'));
        }
        // Only send things that look like a DeepL key, so a mistyped variable name (e.g. $DB_PASSWORD)
        // never sends another secret to DeepL.
        if (!DeepLProvider::looksLikeKey($key)) {
            return $this->asFailure(Craft::t('content-translate', 'This doesn’t look like a DeepL API key.'));
        }

        try {
            $usage = (new DeepLProvider($key))->usage();
        } catch (\Throwable $e) {
            return $this->asFailure(Msg::forUser($e));
        }

        $formatter = Craft::$app->getFormatter();
        $plan = $usage['free'] ? 'DeepL API Free' : 'DeepL API Pro';
        $message = $usage['limit']
            ? Craft::t('content-translate', 'Connected to {plan}. {used} of {limit} characters used this month ({pct}%).', [
                'plan' => $plan,
                'used' => $formatter->asInteger($usage['used']),
                'limit' => $formatter->asInteger($usage['limit']),
                'pct' => $formatter->asDecimal($usage['used'] / $usage['limit'] * 100, 1),
            ])
            : Craft::t('content-translate', 'Connected to {plan}. {used} characters used this month.', [
                'plan' => $plan,
                'used' => $formatter->asInteger($usage['used']),
            ]);

        return $this->asSuccess($message, $usage);
    }
}
