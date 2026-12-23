<?php

declare(strict_types=1);

namespace Mangati\Sicoob;

use Mangati\Sicoob\Dto\AuthenticationToken;
use Mangati\Sicoob\Dto\Pix\ConsultaPixRequest;
use Mangati\Sicoob\Dto\Pix\ConsultaPixResponse;
use Mangati\Sicoob\Dto\Pix\NovaCobrancaVencimentoRequest;
use Mangati\Sicoob\Dto\Pix\NovaCobrancaVencimentoResponse;
use Mangati\Sicoob\Dto\Pix\ConfigurarWebhookRequest;
use Mangati\Sicoob\Dto\Pix\ConfigurarWebhookResponse;
use Mangati\Sicoob\Dto\Pix\ConsultarWebhookRequest;
use Mangati\Sicoob\Dto\Pix\ConsultarWebhookResponse;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Sicoob Pix specific client.
 *
 * @author Rogerio Lino <rogeriolino@gmail.com>
 */
final class SicoobPixClient extends SicoobClientBase
{
    private const PROD_API_URL = 'https://api.sicoob.com.br/pix/api/v2';
    private const SANDBOX_API_URL = 'https://sandbox.sicoob.com.br/sicoob/sandbox/pix/api/v2';

    public function __construct(HttpClientInterface $client)
    {
        parent::__construct(
            $client,
            self::PROD_API_URL,
            self::SANDBOX_API_URL,
        );
    }

    public function consultaPix(AuthenticationToken $token, ConsultaPixRequest $request): ConsultaPixResponse
    {
        return $this->authenticatedRequest(
            method: 'GET',
            path: '/pix',
            token: $token,
            requestData: $request,
            expectedStatusCode: 200,
            responseType: ConsultaPixResponse::class
        );
    }

    public function novaCobrancaVencimento(
        AuthenticationToken $token,
        string $txid,
        NovaCobrancaVencimentoRequest $request
    ): NovaCobrancaVencimentoResponse {
        return $this->authenticatedRequest(
            method: 'PUT',
            path: sprintf('/cobv/%s', $txid),
            token: $token,
            requestData: $request,
            expectedStatusCode: 201,
            responseType: NovaCobrancaVencimentoResponse::class
        );
    }

    /** Cadastra a URL notificada dos Pix recebidos na chave, ou troca a que já existe. */
    public function configurarWebhook(
        AuthenticationToken $token,
        ConfigurarWebhookRequest $request
    ): ConfigurarWebhookResponse {
        return $this->authenticatedRequest(
            method: 'PUT',
            path: sprintf('/webhook/%s', rawurlencode($request->chave)),
            token: $token,
            requestData: $request,
            // 200 na especificação do Banco Central; sem confirmação de qual o Sicoob usa
            expectedStatusCode: [200, 201, 204],
            responseType: ConfigurarWebhookResponse::class
        );
    }

    /** Sem webhook na chave, a API responde 404 (SicoobException). */
    public function consultarWebhook(
        AuthenticationToken $token,
        ConsultarWebhookRequest $request
    ): ConsultarWebhookResponse {
        return $this->authenticatedRequest(
            method: 'GET',
            path: sprintf('/webhook/%s', rawurlencode($request->chave)),
            token: $token,
            requestData: [],
            expectedStatusCode: 200,
            responseType: ConsultarWebhookResponse::class
        );
    }
}
