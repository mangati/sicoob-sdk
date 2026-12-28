<?php

declare(strict_types=1);

namespace Mangati\Sicoob;

use Mangati\Financial\Clock\SystemClock;
use Mangati\Financial\Exception\ApiException;
use Mangati\Financial\Http\HttpTransport;
use Mangati\Financial\Token\AccessToken;
use Mangati\Financial\Token\InMemoryTokenStore;
use Mangati\Financial\Token\TokenStoreInterface;
use Mangati\Financial\Util\Data;
use Mangati\Sicoob\Dto\AuthenticationToken;
use Mangati\Sicoob\Dto\CobrancaBancaria\AlterarBoletoRequest;
use Mangati\Sicoob\Dto\CobrancaBancaria\AlterarPagadorRequest;
use Mangati\Sicoob\Dto\CobrancaBancaria\AtualizarWebhookRequest;
use Mangati\Sicoob\Dto\CobrancaBancaria\BaixarBoletoRequest;
use Mangati\Sicoob\Dto\CobrancaBancaria\CadastrarWebhookRequest;
use Mangati\Sicoob\Dto\CobrancaBancaria\ConsultaBoletoRequest;
use Mangati\Sicoob\Dto\CobrancaBancaria\ConsultarWebhooksRequest;
use Mangati\Sicoob\Dto\CobrancaBancaria\IncluirBoletoRequest;
use Mangati\Sicoob\Dto\CobrancaBancaria\SegundaViaBoletoRequest;
use Mangati\Sicoob\Dto\ContaCorrente\ConsultaExtratoRequest;
use Mangati\Sicoob\Dto\ContaCorrente\ConsultaSaldoRequest;
use Mangati\Sicoob\Dto\Credenciais;
use Mangati\Sicoob\Dto\Pix\ConfigurarWebhookRequest;
use Mangati\Sicoob\Dto\Pix\ConsultaPixRequest;
use Mangati\Sicoob\Dto\Pix\ConsultarWebhookRequest;
use Mangati\Sicoob\Dto\Pix\NovaCobrancaVencimentoRequest;
use Mangati\Sicoob\Dto\Pix\NovaCobrancaVencimentoResponse;
use Mangati\Sicoob\Exception\SicoobException;
use Mangati\Sicoob\Model\CobrancaBancaria\Boleto;
use Mangati\Sicoob\Model\CobrancaBancaria\Webhook;
use Mangati\Sicoob\Model\ContaCorrente\Extrato;
use Mangati\Sicoob\Model\ContaCorrente\Saldo;
use Mangati\Sicoob\Model\Pix\Pix;
use Mangati\Sicoob\Types\CobrancaBancaria\TipoMovimentoWebhook;
use Mangati\Sicoob\Types\TokenScope;
use Psr\Clock\ClockInterface;
use Symfony\Component\Serializer\Exception\ExceptionInterface as SerializerException;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface as HttpClientException;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * As APIs de boleto, Pix e conta corrente do Sicoob, com um aplicativo.
 *
 * Cuida do token de cada operação, só com o escopo dela, e o reaproveita
 * enquanto vale. Todo erro é uma ApiException; as recusas, SicoobException.
 */
final class SicoobClient
{
    private const PROVIDER = 'Sicoob';
    private const TOKEN_MARGIN_SECONDS = 30;
    private const HTTP_UNAUTHORIZED = 401;
    private const HTTP_NOT_FOUND = 404;

    private readonly HttpTransport $http;
    private readonly TokenStoreInterface $tokens;
    private readonly SicoobCobrancaBancariaClient $cobranca;
    private readonly SicoobPixClient $pix;
    private readonly SicoobContaCorrenteClient $contaCorrente;

    public function __construct(
        HttpClientInterface $httpClient,
        private readonly Credenciais $credenciais,
        ?TokenStoreInterface $tokens = null,
        private readonly ClockInterface $clock = new SystemClock(),
    ) {
        if (null !== $credenciais->certificado) {
            $httpClient = $httpClient->withOptions([
                'local_cert' => $credenciais->certificado,
                'local_pk' => $credenciais->chavePrivada,
            ]);
        }
        $this->http = new HttpTransport($httpClient, self::PROVIDER, static fn (array $body): ?string => null);
        $this->tokens = $tokens ?? new InMemoryTokenStore($clock);
        $this->cobranca = new SicoobCobrancaBancariaClient($httpClient);
        $this->pix = new SicoobPixClient($httpClient);
        $this->contaCorrente = new SicoobContaCorrenteClient($httpClient);
    }

    /**
     * Se a exceção tiver isUncertain, o boleto pode ter sido incluído.
     *
     * @throws ApiException
     */
    public function incluirBoleto(Boleto $boleto): Boleto
    {
        $response = $this->call(
            TokenScope::COBRANCA_BOLETOS_INCLUIR,
            fn (AuthenticationToken $token) => $this->cobranca->incluirBoleto(
                $token,
                new IncluirBoletoRequest($boleto),
            ),
        );

        return $response->resultado ?? throw $this->http->invalid('a resposta não tem o boleto');
    }

    /** @throws ApiException */
    public function consultarBoleto(ConsultaBoletoRequest $request): Boleto
    {
        return $this->call(
            TokenScope::COBRANCA_BOLETOS_CONSULTAR,
            fn (AuthenticationToken $token) => $this->cobranca->consultarBoleto($token, $request),
        )->resultado;
    }

    /** @throws ApiException */
    public function segundaViaBoleto(SegundaViaBoletoRequest $request): Boleto
    {
        return $this->call(
            TokenScope::COBRANCA_BOLETOS_CONSULTAR,
            fn (AuthenticationToken $token) => $this->cobranca->segundaViaBoleto($token, $request),
        )->resultado;
    }

    /**
     * Altera um dado de um boleto registrado, como AlteracaoBoleto::vencimento().
     *
     * @throws ApiException
     */
    public function alterarBoleto(AlterarBoletoRequest $request): void
    {
        $this->call(
            TokenScope::COBRANCA_BOLETOS_ALTERAR,
            fn (AuthenticationToken $token) => $this->cobranca->alterarBoleto($token, $request),
        );
    }

    /**
     * Altera o cadastro do pagador, encontrado pelo CPF ou CNPJ.
     *
     * @throws ApiException
     */
    public function alterarPagador(AlterarPagadorRequest $request): void
    {
        $this->call(
            TokenScope::COBRANCA_BOLETOS_ALTERAR,
            fn (AuthenticationToken $token) => $this->cobranca->alterarPagador($token, $request),
        );
    }

    /**
     * Pede a baixa do boleto, que não pode mais ser pago.
     *
     * @throws ApiException
     */
    public function baixarBoleto(BaixarBoletoRequest $request): void
    {
        $this->call(
            TokenScope::COBRANCA_BOLETOS_ALTERAR,
            fn (AuthenticationToken $token) => $this->cobranca->baixarBoleto($token, $request),
        );
    }

    /**
     * @return list<Webhook>
     * @throws ApiException
     */
    public function consultarWebhooksBoletos(?TipoMovimentoWebhook $tipo = null): array
    {
        return array_values($this->call(
            TokenScope::COBRANCA_BOLETOS_WEBHOOKS_CONSULTAR,
            fn (AuthenticationToken $token) => $this->cobranca->consultarWebhooks(
                $token,
                new ConsultarWebhooksRequest(codigoTipoMovimento: $tipo),
            ),
        )->resultado);
    }

    /**
     * @return int o id do webhook
     * @throws ApiException
     */
    public function cadastrarWebhookBoletos(CadastrarWebhookRequest $request): int
    {
        return $this->call(
            TokenScope::COBRANCA_BOLETOS_WEBHOOKS_INCLUIR,
            fn (AuthenticationToken $token) => $this->cobranca->cadastrarWebhook($token, $request),
        )->resultado->idWebhook;
    }

    /**
     * Ao mudar a URL, o webhook volta a aguardar a validação do Sicoob.
     *
     * @throws ApiException
     */
    public function atualizarWebhookBoletos(AtualizarWebhookRequest $request): void
    {
        $this->call(
            TokenScope::COBRANCA_BOLETOS_WEBHOOKS_ALTERAR,
            fn (AuthenticationToken $token) => $this->cobranca->atualizarWebhook($token, $request),
        );
    }

    /**
     * Cria uma cobrança Pix com vencimento.
     *
     * @param string $txid a referência única da cobrança: de 26 a 35 letras e números
     * @throws ApiException
     */
    public function criarCobrancaPix(
        string $txid,
        NovaCobrancaVencimentoRequest $request,
    ): NovaCobrancaVencimentoResponse {
        return $this->call(
            TokenScope::PIX_COBV_WRITE,
            fn (AuthenticationToken $token) => $this->pix->novaCobrancaVencimento($token, $txid, $request),
        );
    }

    /**
     * Os Pix recebidos.
     *
     * @return list<Pix>
     * @throws ApiException
     */
    public function consultarPix(ConsultaPixRequest $request): array
    {
        return array_values($this->call(
            TokenScope::PIX_READ,
            fn (AuthenticationToken $token) => $this->pix->consultaPix($token, $request),
        )->pix);
    }

    /**
     * @return string|null a URL cadastrada para a chave
     * @throws ApiException
     */
    public function consultarWebhookPix(string $chave): ?string
    {
        try {
            $url = $this->call(
                TokenScope::PIX_WEBHOOK_READ,
                fn (AuthenticationToken $token) => $this->pix->consultarWebhook(
                    $token,
                    new ConsultarWebhookRequest($chave),
                ),
            )->webhookUrl;
        } catch (ApiException $e) {
            return self::HTTP_NOT_FOUND === $e->statusCode ? null : throw $e;
        }

        return '' === $url ? null : $url;
    }

    /**
     * Cadastra a URL avisada dos Pix recebidos na chave, ou troca a que já existe.
     *
     * @throws ApiException
     */
    public function configurarWebhookPix(string $chave, string $url): void
    {
        $this->call(
            TokenScope::PIX_WEBHOOK_WRITE,
            fn (AuthenticationToken $token) => $this->pix->configurarWebhook(
                $token,
                new ConfigurarWebhookRequest($chave, $url),
            ),
        );
    }

    /** @throws ApiException */
    public function consultarExtrato(ConsultaExtratoRequest $request): Extrato
    {
        return $this->call(
            TokenScope::CONTA_CORRENTE_EXTRATO,
            fn (AuthenticationToken $token) => $this->contaCorrente->consultaExtrato($token, $request),
        )->resultado;
    }

    /** @throws ApiException */
    public function consultarSaldo(int $numeroContaCorrente): Saldo
    {
        return $this->call(
            TokenScope::CONTA_CORRENTE_SALDO,
            fn (AuthenticationToken $token) => $this->contaCorrente->consultaSaldo(
                $token,
                new ConsultaSaldoRequest($numeroContaCorrente),
            ),
        )->resultado;
    }

    /**
     * @template T
     * @param callable(AuthenticationToken): T $send
     * @return T
     */
    private function call(TokenScope $scope, callable $send): mixed
    {
        $token = $this->token($scope);
        try {
            return $this->send($send, $token);
        } catch (SicoobException $e) {
            if ($this->credenciais->isSandbox() || self::HTTP_UNAUTHORIZED !== $e->statusCode) {
                throw $e;
            }
        }
        // o token deixou de valer antes da hora: tenta uma vez com outro
        if ($this->token($scope)->accessToken === $token->accessToken) {
            $this->tokens->delete($this->tokenKey($scope));
        }

        return $this->send($send, $this->token($scope));
    }

    /**
     * @template T
     * @param callable(AuthenticationToken): T $send
     * @return T
     */
    private function send(callable $send, AuthenticationToken $token): mixed
    {
        try {
            return $send($token);
        } catch (HttpClientException $e) {
            throw new ApiException(
                self::PROVIDER,
                'sem resposta: ' . $e->getMessage(),
                isUncertain: true,
                previous: $e,
            );
        } catch (SerializerException $e) {
            throw new ApiException(
                self::PROVIDER,
                'a resposta não tem o formato esperado',
                isUncertain: true,
                previous: $e,
            );
        }
    }

    private function token(TokenScope $scope): AuthenticationToken
    {
        $clientId = $this->credenciais->clientId;
        if (null !== $this->credenciais->sandboxAccessToken) {
            return SicoobClientBase::sandboxToken($clientId, $this->credenciais->sandboxAccessToken);
        }
        $token = $this->tokens->get($this->tokenKey($scope), fn (): AccessToken => $this->newToken($scope));

        return new AuthenticationToken($clientId, 'Bearer', $token->value, 0, 0, [$scope]);
    }

    private function tokenKey(TokenScope $scope): string
    {
        return 'sicoob_' . hash('sha256', $this->credenciais->clientId . "\n" . $scope->value);
    }

    private function newToken(TokenScope $scope): AccessToken
    {
        try {
            $body = $this->http->json('POST', SicoobClientBase::TOKEN_API_URL, ['body' => [
                'grant_type' => SicoobClientBase::OAUTH_GRANT_TYPE,
                'client_id' => $this->credenciais->clientId,
                'scope' => $scope->value,
            ]]);
        } catch (ApiException $e) {
            // nada foi pedido ainda além do token
            throw $e->isUncertain || null === $e->statusCode
                ? $e->asCertain()
                : new SicoobException(SicoobClientBase::TOKEN_API_URL, $e->statusCode, $e->body);
        }
        $token = Data::string($body, 'access_token') ?? throw new ApiException(
            self::PROVIDER,
            'a resposta não tem o token de acesso',
        );
        $seconds = is_numeric($body['expires_in'] ?? null) ? (int) $body['expires_in'] : 0;

        return new AccessToken($token, $this->clock->now()->modify(
            sprintf('+%d seconds', max(0, $seconds - self::TOKEN_MARGIN_SECONDS)),
        ));
    }
}
