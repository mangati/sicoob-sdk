<?php

declare(strict_types=1);

namespace Mangati\Sicoob\Tests;

use Mangati\Sicoob\Dto\AuthenticationToken;
use Mangati\Sicoob\Dto\CobrancaBancaria\AtualizarWebhookRequest;
use Mangati\Sicoob\Dto\CobrancaBancaria\CadastrarWebhookRequest;
use Mangati\Sicoob\Dto\CobrancaBancaria\ConsultarWebhooksRequest;
use Mangati\Sicoob\Dto\Pix\ConfigurarWebhookRequest;
use Mangati\Sicoob\Dto\Pix\ConsultarWebhookRequest;
use Mangati\Sicoob\Exception\SicoobException;
use Mangati\Sicoob\SicoobCobrancaBancariaClient;
use Mangati\Sicoob\SicoobPixClient;
use Mangati\Sicoob\Types\CobrancaBancaria\TipoMovimentoWebhook;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

/**
 * @author Rogerio Lino <rogeriolino@gmail.com>
 */
class SicoobWebhookTest extends TestCase
{
    private const CLIENT_ID = 'testClientId';
    private const ACCESS_TOKEN = 'testAccessToken';
    private const COBRANCA_URL = 'https://api.sicoob.com.br/cobranca-bancaria/v3';
    private const PIX_URL = 'https://api.sicoob.com.br/pix/api/v2';
    private const URL = 'https://example.com/webhook';

    public function testCadastrarWebhook(): void
    {
        $client = $this->client('POST', self::COBRANCA_URL . '/webhooks', 201, '{"resultado":{"idWebhook":1234}}', [
            'url' => self::URL,
            'codigoTipoMovimento' => 7,
            'codigoPeriodoMovimento' => 1,
        ]);

        $response = (new SicoobCobrancaBancariaClient($client))
            ->cadastrarWebhook($this->token(), new CadastrarWebhookRequest(self::URL));

        $this->assertSame(1234, $response->resultado->idWebhook);
    }

    public function testConsultarWebhooks(): void
    {
        $client = $this->client(
            'GET',
            self::COBRANCA_URL . '/webhooks?codigoTipoMovimento=7',
            200,
            TestUtils::readResource('consultar-webhooks-response.json'),
        );

        $response = (new SicoobCobrancaBancariaClient($client))->consultarWebhooks(
            $this->token(),
            new ConsultarWebhooksRequest(codigoTipoMovimento: TipoMovimentoWebhook::PAGAMENTO),
        );

        $this->assertCount(1, $response->resultado);
        $webhook = $response->resultado[0];
        $this->assertSame(4, $webhook->idWebhook);
        $this->assertSame('https://webhook.com', $webhook->url);
        $this->assertSame(3, $webhook->codigoSituacao);
        $this->assertSame('Erro ao enviar notificação', $webhook->descricaoMotivoInativacao);
    }

    public function testConsultarWebhooksSemNenhumCadastrado(): void
    {
        $client = $this->client('GET', self::COBRANCA_URL . '/webhooks', 204, '');

        $response = (new SicoobCobrancaBancariaClient($client))
            ->consultarWebhooks($this->token(), new ConsultarWebhooksRequest());

        $this->assertSame([], $response->resultado);
    }

    public function testAtualizarWebhook(): void
    {
        $client = $this->client('PATCH', self::COBRANCA_URL . '/webhooks/4', 204, '', ['url' => self::URL]);

        (new SicoobCobrancaBancariaClient($client))
            ->atualizarWebhook($this->token(), new AtualizarWebhookRequest(4, self::URL));

        $this->assertSame(1, $client->getRequestsCount());
    }

    /** @dataProvider statusDeSucesso */
    public function testConfigurarWebhookPix(int $status): void
    {
        $url = self::PIX_URL . '/webhook/%2B5527999990000';
        $client = $this->client('PUT', $url, $status, '', ['webhookUrl' => self::URL]);

        (new SicoobPixClient($client))
            ->configurarWebhook($this->token(), new ConfigurarWebhookRequest('+5527999990000', self::URL));

        $this->assertSame(1, $client->getRequestsCount());
    }

    /** @return array<array{int}> */
    public static function statusDeSucesso(): array
    {
        return [[200], [201], [204]];
    }

    public function testConfigurarWebhookPixRecusado(): void
    {
        $url = self::PIX_URL . '/webhook/chave';
        $client = $this->client('PUT', $url, 403, '{"title":"Acesso Negado"}', ['webhookUrl' => self::URL]);

        $this->expectException(SicoobException::class);

        (new SicoobPixClient($client))
            ->configurarWebhook($this->token(), new ConfigurarWebhookRequest('chave', self::URL));
    }

    public function testConsultarWebhookPix(): void
    {
        $body = '{"webhookUrl":"https://webhook.com","chave":"chave","criacao":"2026-12-01T10:00:00Z"}';
        $client = $this->client('GET', self::PIX_URL . '/webhook/chave', 200, $body);

        $response = (new SicoobPixClient($client))
            ->consultarWebhook($this->token(), new ConsultarWebhookRequest('chave'));

        $this->assertSame('https://webhook.com', $response->webhookUrl);
        $this->assertSame('chave', $response->chave);
    }

    /** @param ?array<string, mixed> $expectedBody */
    private function client(
        string $expectedMethod,
        string $expectedUrl,
        int $status,
        string $body,
        ?array $expectedBody = null
    ): MockHttpClient {
        return new MockHttpClient(
            function (
                $method,
                $url,
                $options
            ) use (
                $expectedMethod,
                $expectedUrl,
                $status,
                $body,
                $expectedBody
            ): MockResponse {
                $this->assertSame($expectedMethod, $method);
                $this->assertSame($expectedUrl, $url);
                $this->assertContains(sprintf('Authorization: Bearer %s', self::ACCESS_TOKEN), $options['headers']);
                $this->assertContains(sprintf('client_id: %s', self::CLIENT_ID), $options['headers']);
                if (null !== $expectedBody) {
                    $this->assertSame($expectedBody, json_decode($options['body'], true));
                }

                return new MockResponse($body, ['http_code' => $status]);
            },
        );
    }

    private function token(): AuthenticationToken
    {
        return new AuthenticationToken(
            clientId: self::CLIENT_ID,
            accessToken: self::ACCESS_TOKEN,
            tokenType: 'Bearer',
            expiresIn: 1,
            refreshExpiresIn: 1,
            scopes: [],
        );
    }
}
