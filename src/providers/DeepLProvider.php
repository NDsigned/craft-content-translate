<?php

namespace quicktranslate\providers;

use Craft;
use GuzzleHttp\Exception\RequestException;
use yii\base\Exception;

class DeepLProvider implements ProviderInterface
{
    public function __construct(private readonly string $apiKey)
    {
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

        $host = $this->isFreeKey() ? 'https://api-free.deepl.com' : 'https://api.deepl.com';
        try {
            $response = Craft::createGuzzleClient()->post("$host/v2/translate", [
                'headers' => ['Authorization' => "DeepL-Auth-Key $this->apiKey"],
                'json' => $body,
                'timeout' => 30,
            ]);
        } catch (RequestException $e) {
            $status = $e->getResponse()?->getStatusCode();
            throw new Exception(match ($status) {
                403 => 'DeepL rejected the API key.',
                456 => 'DeepL quota for this month is used up.',
                429 => 'Too many requests to DeepL, try again in a moment.',
                default => 'DeepL request failed' . ($status ? " ($status)" : '') . '.',
            }, 0, $e);
        }

        $data = json_decode((string)$response->getBody(), true);
        $out = array_column($data['translations'] ?? [], 'text');
        if (count($out) !== count($keys)) {
            throw new Exception('Unexpected response from DeepL.');
        }
        return array_combine($keys, $out);
    }
}
