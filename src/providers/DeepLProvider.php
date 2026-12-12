<?php

namespace ndsigned\contenttranslate\providers;

use Craft;
use GuzzleHttp\ClientInterface;
use GuzzleHttp\Exception\RequestException;
use ndsigned\contenttranslate\support\Msg;
use yii\base\UserException;

class DeepLProvider implements ProviderInterface
{
    /**
     * @param ClientInterface|null $client Injected in tests; Craft's configured Guzzle client otherwise
     */
    public function __construct(private readonly string $apiKey, private readonly ?ClientInterface $client = null)
    {
    }

    /**
     * DeepL keys are a UUID, with ":fx" at the end for the free plan.
     */
    public static function looksLikeKey(string $key): bool
    {
        return (bool)preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}(:fx)?$/i', $key);
    }

    public function isFreeKey(): bool
    {
        return str_ends_with($this->apiKey, ':fx');
    }

    public function translate(array $texts, ?string $sourceLang, string $targetLang, bool $html): array
    {
        if (!$texts) {
            return [];
        }
        $keys = array_keys($texts);
        $body = [
            'text' => array_values($texts),
            'target_lang' => $targetLang,
        ];
        if ($sourceLang) {
            $body['source_lang'] = $sourceLang;
        }
        if ($html) {
            $body['tag_handling'] = 'html';
        }

        $data = $this->request('POST', '/v2/translate', ['json' => $body]);
        $out = array_column($data['translations'] ?? [], 'text');
        if (count($out) !== count($keys)) {
            throw new UserException(Msg::t('Unexpected response from DeepL.'));
        }
        return array_combine($keys, $out);
    }

    /**
     * Uses DeepL's own language detection on the first 200 characters of each text, so it costs little.
     */
    public function detect(array $texts, string $targetLang): array
    {
        $samples = array_filter(array_map(fn(string $t) => mb_substr(trim($t), 0, 200), $texts), fn(string $t) => $t !== '');
        $out = array_fill_keys(array_keys($texts), null);
        if (!$samples) {
            return $out;
        }
        $data = $this->request('POST', '/v2/translate', ['json' => [
            'text' => array_values($samples),
            'target_lang' => $targetLang,
        ]]);
        $detected = array_column($data['translations'] ?? [], 'detected_source_language');
        if (count($detected) !== count($samples)) {
            return $out;
        }
        foreach (array_keys($samples) as $i => $key) {
            $out[$key] = $detected[$i] ? strtoupper(explode('-', (string)$detected[$i])[0]) : null;
        }
        return $out;
    }

    /**
     * Characters used and allowed in the current billing period.
     * @return array{used: int, limit: int|null, free: bool}
     */
    public function usage(): array
    {
        $data = $this->request('GET', '/v2/usage');
        return [
            'used' => (int)($data['character_count'] ?? 0),
            'limit' => isset($data['character_limit']) ? (int)$data['character_limit'] : null,
            'free' => $this->isFreeKey(),
        ];
    }

    private function request(string $method, string $path, array $options = []): array
    {
        $host = $this->isFreeKey() ? 'https://api-free.deepl.com' : 'https://api.deepl.com';
        try {
            $response = ($this->client ?? Craft::createGuzzleClient())->request($method, $host . $path, $options + [
                'headers' => ['Authorization' => "DeepL-Auth-Key $this->apiKey"],
                'timeout' => 30,
            ]);
        } catch (RequestException $e) {
            $status = $e->getResponse()?->getStatusCode();
            throw new UserException(match ($status) {
                403 => Msg::t('DeepL rejected the API key.'),
                456 => Msg::t('DeepL quota for this month is used up.'),
                429 => Msg::t('Too many requests to DeepL, try again in a moment.'),
                default => $status
                    ? Msg::t('DeepL request failed ({status}).', ['status' => $status])
                    : Msg::t('DeepL request failed.'),
            }, 0, $e);
        } catch (\GuzzleHttp\Exception\GuzzleException $e) {
            throw new UserException(Msg::t('Could not reach DeepL.'), 0, $e);
        }
        return json_decode((string)$response->getBody(), true) ?? [];
    }
}
