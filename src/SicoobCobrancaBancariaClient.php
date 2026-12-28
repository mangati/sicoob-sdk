<?php

declare(strict_types=1);

namespace Mangati\Sicoob;

use Mangati\Sicoob\Dto\AuthenticationToken;
use Mangati\Sicoob\Dto\CobrancaBancaria\BaixarBoletoRequest;
use Mangati\Sicoob\Dto\CobrancaBancaria\BaixarBoletoResponse;
use Mangati\Sicoob\Dto\CobrancaBancaria\ConsultaBoletoRequest;
use Mangati\Sicoob\Dto\CobrancaBancaria\ConsultaBoletoResponse;
use Mangati\Sicoob\Dto\CobrancaBancaria\ConsultarMovimentacoesRequest;
use Mangati\Sicoob\Dto\CobrancaBancaria\ConsultarMovimentacoesResponse;
use Mangati\Sicoob\Dto\CobrancaBancaria\DownloadMovimentacoesRequest;
use Mangati\Sicoob\Dto\CobrancaBancaria\DownloadMovimentacoesResponse;
use Mangati\Sicoob\Dto\CobrancaBancaria\ProrrogarDatasVencimentoRequest;
use Mangati\Sicoob\Dto\CobrancaBancaria\ProrrogarDatasVencimentoResponse;
use Mangati\Sicoob\Dto\CobrancaBancaria\IncluirBoletoRequest;
use Mangati\Sicoob\Dto\CobrancaBancaria\SegundaViaBoletoRequest;
use Mangati\Sicoob\Dto\CobrancaBancaria\SegundaViaBoletoResponse;
use Mangati\Sicoob\Dto\CobrancaBancaria\IncluirBoletoResponse;
use Mangati\Sicoob\Dto\CobrancaBancaria\SolicitarMovimentacoesRequest;
use Mangati\Sicoob\Dto\CobrancaBancaria\SolicitarMovimentacoesResponse;
use Mangati\Sicoob\Dto\CobrancaBancaria\AlterarBoletoRequest;
use Mangati\Sicoob\Dto\CobrancaBancaria\AlterarPagadorRequest;
use Mangati\Sicoob\Dto\CobrancaBancaria\AtualizarWebhookRequest;
use Mangati\Sicoob\Dto\CobrancaBancaria\AtualizarWebhookResponse;
use Mangati\Sicoob\Dto\CobrancaBancaria\CadastrarWebhookRequest;
use Mangati\Sicoob\Dto\CobrancaBancaria\CadastrarWebhookResponse;
use Mangati\Sicoob\Dto\CobrancaBancaria\ConsultarWebhooksRequest;
use Mangati\Sicoob\Dto\CobrancaBancaria\ConsultarWebhooksResponse;
use stdClass;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Sicoob Cobrança Bancária specific client.
 *
 * @author Rogerio Lino <rogeriolino@gmail.com>
 */
final class SicoobCobrancaBancariaClient extends SicoobClientBase
{
    private const PROD_API_URL = 'https://api.sicoob.com.br/cobranca-bancaria/v3';
    private const SANDBOX_API_URL = 'https://sandbox.sicoob.com.br/sicoob/sandbox/cobranca-bancaria/v3';

    public function __construct(HttpClientInterface $client)
    {
        parent::__construct(
            $client,
            self::PROD_API_URL,
            self::SANDBOX_API_URL,
        );
    }

    public function incluirBoleto(
        AuthenticationToken $token,
        IncluirBoletoRequest $request
    ): IncluirBoletoResponse {
        return $this->authenticatedRequest(
            method: 'POST',
            path: '/boletos',
            token: $token,
            requestData: $request->boleto,
            expectedStatusCode: 200,
            responseType: IncluirBoletoResponse::class
        );
    }

    /** Altera um dado de um boleto registrado: vencimento, multa, valor... */
    public function alterarBoleto(AuthenticationToken $token, AlterarBoletoRequest $request): void
    {
        $this->authenticatedRequest(
            method: 'PATCH',
            path: sprintf('/boletos/%d', $request->nossoNumero),
            token: $token,
            requestData: [
                'numeroCliente' => $request->numeroCliente,
                'codigoModalidade' => $request->codigoModalidade,
                $request->alteracao->objeto => $request->alteracao->dados,
            ],
            expectedStatusCode: 204,
            responseType: stdClass::class,
        );
    }

    /** Altera o cadastro do pagador, encontrado pelo CPF ou CNPJ. */
    public function alterarPagador(AuthenticationToken $token, AlterarPagadorRequest $request): void
    {
        $this->authenticatedRequest(
            method: 'PUT',
            path: '/pagadores',
            token: $token,
            requestData: ['numeroCliente' => $request->numeroCliente, ...get_object_vars($request->pagador)],
            expectedStatusCode: 204,
            responseType: stdClass::class,
        );
    }

    /**
     * @deprecated a rota não existe na v3 da API, que responde 404: use alterarBoleto()
     *     com AlteracaoBoleto::vencimento()
     */
    public function prorrogarDatasVencimento(
        AuthenticationToken $token,
        ProrrogarDatasVencimentoRequest $request
    ): ProrrogarDatasVencimentoResponse {
        return $this->authenticatedRequest(
            method: 'PATCH',
            path: '/boletos/prorrogacoes/data-vencimento',
            token: $token,
            requestData: $request->prorrogacoes,
            expectedStatusCode: 207,
            responseType: ProrrogarDatasVencimentoResponse::class
        );
    }

    public function segundaViaBoleto(
        AuthenticationToken $token,
        SegundaViaBoletoRequest $request
    ): SegundaViaBoletoResponse {
        return $this->authenticatedRequest(
            method: 'GET',
            path: '/boletos/segunda-via',
            token: $token,
            requestData: $request,
            expectedStatusCode: 200,
            responseType: SegundaViaBoletoResponse::class
        );
    }

    public function consultarBoleto(
        AuthenticationToken $token,
        ConsultaBoletoRequest $request
    ): ConsultaBoletoResponse {
        return $this->authenticatedRequest(
            method: 'GET',
            path: '/boletos',
            token: $token,
            requestData: $request,
            expectedStatusCode: 200,
            responseType: ConsultaBoletoResponse::class
        );
    }

    public function baixarBoleto(
        AuthenticationToken $token,
        BaixarBoletoRequest $request
    ): BaixarBoletoResponse {
        return $this->authenticatedRequest(
            method: 'POST',
            path: sprintf('/boletos/%s/baixar', $request->nossoNumero),
            token: $token,
            requestData: $request,
            expectedStatusCode: 204,
            responseType: BaixarBoletoResponse::class,
        );
    }

    public function solicitarMovimentacoes(
        AuthenticationToken $token,
        SolicitarMovimentacoesRequest $request
    ): SolicitarMovimentacoesResponse {
        return $this->authenticatedRequest(
            method: 'POST',
            path: '/boletos/movimentacoes',
            token: $token,
            requestData: $request,
            expectedStatusCode: 200,
            responseType: SolicitarMovimentacoesResponse::class,
        );
    }

    public function consultarMovimentacoes(
        AuthenticationToken $token,
        ConsultarMovimentacoesRequest $request
    ): ConsultarMovimentacoesResponse {
        return $this->authenticatedRequest(
            method: 'GET',
            path: '/boletos/movimentacoes',
            token: $token,
            requestData: $request,
            expectedStatusCode: 200,
            responseType: ConsultarMovimentacoesResponse::class,
        );
    }

    public function downloadMovimentacoes(
        AuthenticationToken $token,
        DownloadMovimentacoesRequest $request
    ): DownloadMovimentacoesResponse {
        return $this->authenticatedRequest(
            method: 'GET',
            path: '/boletos/movimentacoes/download',
            token: $token,
            requestData: $request,
            expectedStatusCode: 200,
            responseType: DownloadMovimentacoesResponse::class,
        );
    }

    public function cadastrarWebhook(
        AuthenticationToken $token,
        CadastrarWebhookRequest $request
    ): CadastrarWebhookResponse {
        return $this->authenticatedRequest(
            method: 'POST',
            path: '/webhooks',
            token: $token,
            requestData: $request,
            expectedStatusCode: 201,
            responseType: CadastrarWebhookResponse::class,
        );
    }

    public function consultarWebhooks(
        AuthenticationToken $token,
        ConsultarWebhooksRequest $request
    ): ConsultarWebhooksResponse {
        return $this->authenticatedRequest(
            method: 'GET',
            path: '/webhooks',
            token: $token,
            requestData: [
                ...(null !== $request->idWebhook ? ['idWebhook' => $request->idWebhook] : []),
                ...(null !== $request->codigoTipoMovimento
                    ? ['codigoTipoMovimento' => $request->codigoTipoMovimento->value]
                    : []),
            ],
            // 204: nenhum webhook cadastrado
            expectedStatusCode: [200, 204],
            responseType: ConsultarWebhooksResponse::class,
        );
    }

    /** Ao mudar a URL, o webhook volta a aguardar a validação do Sicoob. */
    public function atualizarWebhook(
        AuthenticationToken $token,
        AtualizarWebhookRequest $request
    ): AtualizarWebhookResponse {
        return $this->authenticatedRequest(
            method: 'PATCH',
            path: sprintf('/webhooks/%d', $request->idWebhook),
            token: $token,
            requestData: $request,
            expectedStatusCode: 204,
            responseType: AtualizarWebhookResponse::class,
        );
    }
}
