<?php

declare(strict_types=1);

namespace Mangati\Sicoob\Tests;

use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

/** Responde com o que o teste preparou e guarda as requisições feitas. */
trait RecordingHttpClientTrait
{
    /** @var list<array{method: string, url: string, options: array<string, mixed>}> */
    private array $requests = [];

    /** @param list<MockResponse> $responses */
    private function httpClient(array $responses): MockHttpClient
    {
        return new MockHttpClient(function (string $method, string $url, array $options) use (&$responses) {
            $this->requests[] = ['method' => $method, 'url' => $url, 'options' => $options];

            return array_shift($responses) ?? $this->fail('Requisição inesperada: ' . $url);
        });
    }

    /** @param array<mixed> $body */
    private static function json(array $body, int $status = 200): MockResponse
    {
        return new MockResponse((string) json_encode($body), ['http_code' => $status]);
    }

    /** @return array<mixed> */
    private function sent(int $index): array
    {
        return json_decode((string) $this->requests[$index]['options']['body'], true);
    }
}
