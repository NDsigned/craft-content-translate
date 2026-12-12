<?php

namespace ndsigned\contenttranslate\tests\unit;

use GuzzleHttp\Client;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use ndsigned\contenttranslate\providers\DeepLProvider;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use yii\base\Exception;

class DeepLProviderTest extends TestCase
{
    private array $history = [];

    private function provider(string $key, array $responses): DeepLProvider
    {
        $this->history = [];
        $stack = HandlerStack::create(new MockHandler($responses));
        $stack->push(Middleware::history($this->history));
        return new DeepLProvider($key, new Client(['handler' => $stack]));
    }

    private function json(array $data, int $status = 200): Response
    {
        return new Response($status, ['Content-Type' => 'application/json'], json_encode($data));
    }

    public function testFreeKeyUsesFreeHostAndSendsBatch(): void
    {
        $provider = $this->provider('abc:fx', [
            $this->json(['translations' => [['text' => 'Summer party'], ['text' => 'Programme']]]),
        ]);

        $result = $provider->translate(['title' => 'Zomerfeest', 'h1' => 'Programma'], 'NL', 'EN-GB', false);

        $this->assertSame(['title' => 'Summer party', 'h1' => 'Programme'], $result);
        $request = $this->history[0]['request'];
        $this->assertSame('POST', $request->getMethod());
        $this->assertSame('https://api-free.deepl.com/v2/translate', (string)$request->getUri());
        $this->assertSame('DeepL-Auth-Key abc:fx', $request->getHeaderLine('Authorization'));
        $body = json_decode((string)$request->getBody(), true);
        $this->assertSame(['Zomerfeest', 'Programma'], $body['text']);
        $this->assertSame('EN-GB', $body['target_lang']);
        $this->assertSame('NL', $body['source_lang']);
        $this->assertArrayNotHasKey('tag_handling', $body);
    }

    public function testProKeyUsesProHostAndHtmlHandling(): void
    {
        $provider = $this->provider('abc', [$this->json(['translations' => [['text' => '<p>Hi</p>']]])]);
        $provider->translate(['x' => '<p>Hoi</p>'], null, 'EN-US', true);

        $request = $this->history[0]['request'];
        $this->assertSame('https://api.deepl.com/v2/translate', (string)$request->getUri());
        $body = json_decode((string)$request->getBody(), true);
        $this->assertSame('html', $body['tag_handling']);
        $this->assertArrayNotHasKey('source_lang', $body);
    }

    public function testNoTextsMeansNoRequest(): void
    {
        $provider = $this->provider('abc:fx', []);
        $this->assertSame([], $provider->translate([], 'NL', 'EN-GB', false));
        $this->assertSame([], $this->history);
    }

    public static function errors(): array
    {
        return [
            [403, 'DeepL rejected the API key.'],
            [456, 'DeepL quota for this month is used up.'],
            [429, 'Too many requests to DeepL, try again in a moment.'],
            [500, 'DeepL request failed (500).'],
        ];
    }

    #[DataProvider('errors')]
    public function testErrorsBecomeReadableMessages(int $status, string $message): void
    {
        $provider = $this->provider('abc:fx', [new Response($status)]);
        $this->expectException(Exception::class);
        $this->expectExceptionMessage($message);
        $provider->translate(['a' => 'b'], 'NL', 'EN-GB', false);
    }

    public function testUnreachable(): void
    {
        $provider = $this->provider('abc:fx', [new ConnectException('down', new Request('POST', 'x'))]);
        $this->expectExceptionMessage('Could not reach DeepL.');
        $provider->translate(['a' => 'b'], 'NL', 'EN-GB', false);
    }

    public function testMismatchedResponseIsRejected(): void
    {
        $provider = $this->provider('abc:fx', [$this->json(['translations' => [['text' => 'only one']]])]);
        $this->expectExceptionMessage('Unexpected response from DeepL.');
        $provider->translate(['a' => 'x', 'b' => 'y'], 'NL', 'EN-GB', false);
    }

    public function testDetectSendsShortSamplesWithoutSourceLanguage(): void
    {
        $provider = $this->provider('k:fx', [$this->json(['translations' => [
            ['text' => 'x', 'detected_source_language' => 'EN'],
            ['text' => 'y', 'detected_source_language' => 'de'],
        ]])]);

        $result = $provider->detect(['a' => str_repeat('Hello world. ', 50), 'b' => '', 'c' => 'Guten Tag'], 'DE');

        $this->assertSame(['a' => 'EN', 'b' => null, 'c' => 'DE'], $result);
        $body = json_decode((string)$this->history[0]['request']->getBody(), true);
        $this->assertArrayNotHasKey('source_lang', $body);
        $this->assertCount(2, $body['text'], 'empty texts are not sent');
        $this->assertSame(200, mb_strlen($body['text'][0]));
    }

    public function testDetectWithOnlyEmptyTextsMakesNoRequest(): void
    {
        $provider = $this->provider('k:fx', []);
        $this->assertSame([0 => null], $provider->detect([' '], 'DE'));
        $this->assertSame([], $this->history);
    }

    public function testUsage(): void
    {
        $provider = $this->provider('abc:fx', [$this->json(['character_count' => 3042, 'character_limit' => 1000000])]);
        $this->assertSame(['used' => 3042, 'limit' => 1000000, 'free' => true], $provider->usage());
        $this->assertSame('GET', $this->history[0]['request']->getMethod());
        $this->assertSame('https://api-free.deepl.com/v2/usage', (string)$this->history[0]['request']->getUri());
    }
}
