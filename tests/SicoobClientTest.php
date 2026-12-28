<?php

declare(strict_types=1);

namespace Mangati\Sicoob\Tests;

use DateTimeImmutable;
use Mangati\Financial\Exception\ApiException;
use Mangati\Financial\Token\InMemoryTokenStore;
use Mangati\Sicoob\Dto\CobrancaBancaria\AlteracaoBoleto;
use Mangati\Sicoob\Dto\CobrancaBancaria\AlterarBoletoRequest;
use Mangati\Sicoob\Dto\CobrancaBancaria\AlterarPagadorRequest;
use Mangati\Sicoob\Dto\CobrancaBancaria\AtualizarWebhookRequest;
use Mangati\Sicoob\Dto\CobrancaBancaria\BaixarBoletoRequest;
use Mangati\Sicoob\Dto\CobrancaBancaria\CadastrarWebhookRequest;
use Mangati\Sicoob\Dto\CobrancaBancaria\ConsultaBoletoRequest;
use Mangati\Sicoob\Dto\CobrancaBancaria\SegundaViaBoletoRequest;
use Mangati\Sicoob\Dto\ContaCorrente\ConsultaExtratoRequest;
use Mangati\Sicoob\Dto\Credenciais;
use Mangati\Sicoob\Dto\Pix\ConsultaPixRequest;
use Mangati\Sicoob\Dto\Pix\NovaCobrancaVencimentoRequest;
use Mangati\Sicoob\Exception\SicoobException;
use Mangati\Sicoob\Model\CobrancaBancaria\Boleto;
use Mangati\Sicoob\Model\CobrancaBancaria\Pagador;
use Mangati\Sicoob\Model\Pix\CalendarioVencimento;
use Mangati\Sicoob\Model\Pix\JurosMulta;
use Mangati\Sicoob\Model\Pix\Pessoa;
use Mangati\Sicoob\Model\Pix\ValorCobranca;
use Mangati\Sicoob\SicoobClient;
use Mangati\Sicoob\Types\CobrancaBancaria\TipoJurosMora;
use Mangati\Sicoob\Types\CobrancaBancaria\TipoMovimentoWebhook;
use Mangati\Sicoob\Types\CobrancaBancaria\TipoMulta;
use Mangati\Sicoob\Types\ContaCorrente\SituacaoBoleto;
use Mangati\Sicoob\Types\Pix\ModalidadeJuros;
use Mangati\Sicoob\Types\Pix\ModalidadeMulta;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\Response\MockResponse;

final class SicoobClientTest extends TestCase
{
    use RecordingHttpClientTrait;

    private const TOKEN_URL = 'https://auth.sicoob.com.br/auth/realms/cooperado/protocol/openid-connect/token';
    private const COBRANCA = 'https://api.sicoob.com.br/cobranca-bancaria/v3';
    private const PIX = 'https://api.sicoob.com.br/pix/api/v2';
    private const TXID = '1f0c3a5e9b7d6c2a8e4f0b1d3c5a7e9f';

    private InMemoryTokenStore $tokens;

    protected function setUp(): void
    {
        $this->tokens = new InMemoryTokenStore();
    }

    public function testIncluirBoleto(): void
    {
        $boleto = $this->client([self::token(), self::resource('incluir-boleto-response.json')])->incluirBoleto(
            new Boleto(
                valor: 10.5,
                tipoMulta: TipoMulta::PERCENTUAL->value,
                valorMulta: 2,
                tipoJurosMora: TipoJurosMora::TAXA_MENSAL->value,
                valorJurosMora: 1,
            ),
        );

        $this->assertNotNull($boleto->nossoNumero);
        [$token, $incluir] = $this->requests;
        $this->assertSame(['POST', self::TOKEN_URL], [$token['method'], $token['url']]);
        $this->assertSame(
            'grant_type=client_credentials&client_id=client-1&scope=boletos_inclusao',
            $token['options']['body'],
        );
        foreach ($this->requests as $request) {
            $this->assertSame('/app.pem', $request['options']['local_cert']);
            $this->assertSame('/app.key', $request['options']['local_pk']);
        }
        $this->assertSame(['POST', self::COBRANCA . '/boletos'], [$incluir['method'], $incluir['url']]);
        $this->assertContains('Authorization: Bearer token-1', $incluir['options']['headers']);
        $this->assertContains('client_id: client-1', $incluir['options']['headers']);
        $this->assertEquals(
            ['valor' => 10.5, 'tipoMulta' => 2, 'valorMulta' => 2, 'tipoJurosMora' => 2, 'valorJurosMora' => 1],
            $this->sent(1),
        );
    }

    public function testConsultarBoletoESegundaVia(): void
    {
        $client = $this->client([
            self::token(),
            self::resource('consulta-boleto-response.json'),
            self::resource('segunda-via-boleto-response.json'),
        ]);

        $boleto = $client->consultarBoleto(new ConsultaBoletoRequest(1, 2, nossoNumero: 3));
        $client->segundaViaBoleto(new SegundaViaBoletoRequest(1, 2, nossoNumero: 3, gerarPdf: true));

        $this->assertSame(SituacaoBoleto::EM_ABERTO, $boleto->situacaoBoleto);
        // o mesmo escopo: um token só
        $this->assertCount(3, $this->requests);
        $this->assertSame(
            self::COBRANCA . '/boletos?numeroCliente=1&codigoModalidade=2&nossoNumero=3',
            $this->requests[1]['url'],
        );
        $this->assertSame(
            self::COBRANCA . '/boletos/segunda-via?numeroCliente=1&codigoModalidade=2&nossoNumero=3&gerarPdf=true',
            $this->requests[2]['url'],
        );
    }

    /** @param array<string, mixed> $expected */
    #[DataProvider('alteracoes')]
    public function testAlterarBoleto(AlteracaoBoleto $alteracao, array $expected): void
    {
        $this->client([self::token(), new MockResponse('', ['http_code' => 204])])
            ->alterarBoleto(new AlterarBoletoRequest(3, 1, 2, $alteracao));

        $this->assertStringContainsString('scope=boletos_alteracao', $this->requests[0]['options']['body']);
        $this->assertSame('PATCH', $this->requests[1]['method']);
        $this->assertSame(self::COBRANCA . '/boletos/3', $this->requests[1]['url']);
        $this->assertSame(['numeroCliente' => 1, 'codigoModalidade' => 2, ...$expected], $this->sent(1));
    }

    /** @return iterable<string, array{AlteracaoBoleto, array<string, mixed>}> */
    public static function alteracoes(): iterable
    {
        $data = new DateTimeImmutable('2027-01-20 15:00');

        yield 'vencimento' => [
            AlteracaoBoleto::vencimento($data),
            ['prorrogacaoVencimento' => ['dataVencimento' => '2027-01-20']],
        ];
        yield 'limite de pagamento' => [
            AlteracaoBoleto::limitePagamento($data),
            ['prorrogacaoLimitePagamento' => ['dataLimitePagamento' => '2027-01-20']],
        ];
        yield 'valor' => [AlteracaoBoleto::valor('10.50'), ['valorNominal' => ['valor' => 10.5]]];
        yield 'abatimento' => [AlteracaoBoleto::abatimento('1.50'), ['abatimento' => ['valorAbatimento' => 1.5]]];
        yield 'multa' => [
            AlteracaoBoleto::multa(TipoMulta::PERCENTUAL, '2.50', $data),
            ['multa' => ['tipoMulta' => 2, 'dataMulta' => '2027-01-20', 'valorMulta' => 2.5]],
        ];
        yield 'sem multa' => [AlteracaoBoleto::multa(TipoMulta::ISENTO), ['multa' => ['tipoMulta' => 0]]];
        yield 'juros' => [
            AlteracaoBoleto::jurosMora(TipoJurosMora::TAXA_MENSAL, '1.50', $data),
            ['jurosMora' => ['tipoJurosMora' => 2, 'dataJurosMora' => '2027-01-20', 'valorJurosMora' => 1.5]],
        ];
        yield 'seu número' => [AlteracaoBoleto::seuNumero('209'), ['seuNumero' => ['seuNumero' => '209']]];
        yield 'espécie' => [
            AlteracaoBoleto::especieDocumento('FAT'),
            ['especieDocumento' => ['codigoEspecieDocumento' => 'FAT']],
        ];
        yield 'pix' => [AlteracaoBoleto::pix(false), ['pix' => ['utilizarPix' => false]]];
    }

    public function testAlterarPagador(): void
    {
        $pagador = new Pagador('98765432185', 'Ana', 'Rua 1', 'Sul', 'Vila', '72320000', 'DF', '');

        $this->client([self::token(), new MockResponse('', ['http_code' => 204])])
            ->alterarPagador(new AlterarPagadorRequest(1, $pagador));

        $this->assertSame(['PUT', self::COBRANCA . '/pagadores'], [
            $this->requests[1]['method'],
            $this->requests[1]['url'],
        ]);
        $this->assertSame([
            'numeroCliente' => 1,
            'numeroCpfCnpj' => '98765432185',
            'nome' => 'Ana',
            'endereco' => 'Rua 1',
            'bairro' => 'Sul',
            'cidade' => 'Vila',
            'cep' => '72320000',
            'uf' => 'DF',
            'email' => '',
        ], $this->sent(1));
    }

    public function testBaixarBoleto(): void
    {
        $this->client([self::token(), new MockResponse('', ['http_code' => 204])])
            ->baixarBoleto(new BaixarBoletoRequest(nossoNumero: 3, numeroCliente: 1, codigoModalidade: 2));

        $this->assertSame(self::COBRANCA . '/boletos/3/baixar', $this->requests[1]['url']);
        $this->assertSame(['numeroCliente' => 1, 'codigoModalidade' => 2], $this->sent(1));
    }

    public function testCobrancaPix(): void
    {
        $request = new NovaCobrancaVencimentoRequest(
            new CalendarioVencimento(new DateTimeImmutable('2026-12-08'), 1),
            new Pessoa('Ana', cpf: '12345678909'),
            new ValorCobranca(
                '10.50',
                multa: new JurosMulta(ModalidadeMulta::PERCENTUAL->value, '2.00'),
                juros: new JurosMulta(ModalidadeJuros::PERCENTUAL_AO_MES_DIAS_CORRIDOS->value, '1.00'),
            ),
            'chave',
            'Serviços',
        );
        $client = $this->client([
            self::token(),
            self::json([
                'calendario' => ['dataDeVencimento' => '2026-12-08', 'validadeAposVencimento' => 1],
                'status' => 'ATIVA',
                'txid' => self::TXID,
                'devedor' => ['nome' => 'Ana'],
                'recebedor' => ['nome' => 'Empresa'],
                'valor' => ['original' => '10.50'],
                'chave' => 'chave',
                'solicitacaoPagador' => 'Serviços',
                'brcode' => '000201',
            ], 201),
        ]);

        $this->assertSame('000201', $client->criarCobrancaPix(self::TXID, $request)->brcode);
        $this->assertSame(self::PIX . '/cobv/' . self::TXID, $this->requests[1]['url']);
        $this->assertSame(['modalidade' => 2, 'valorPerc' => '2.00'], $this->sent(1)['valor']['multa']);
        $this->assertSame(['modalidade' => 3, 'valorPerc' => '1.00'], $this->sent(1)['valor']['juros']);
    }

    public function testConsultarPix(): void
    {
        $pix = $this->client([self::token(), self::json(['pix' => [[
            'endToEndId' => 'E1',
            'valor' => '10.50',
            'horario' => '2026-12-03T10:00:00-03:00',
            'nomePagador' => 'Ana',
            'infoPagador' => '',
            'pagador' => ['nome' => 'Ana', 'cpf' => '12345678909'],
        ]]])])->consultarPix(new ConsultaPixRequest(
            new DateTimeImmutable('2026-12-01'),
            new DateTimeImmutable('2026-12-04'),
            self::TXID,
        ));

        $this->assertCount(1, $pix);
        $this->assertSame('E1', $pix[0]->endToEndId);
        $this->assertStringContainsString('txid=' . self::TXID, $this->requests[1]['url']);
    }

    public function testContaCorrente(): void
    {
        $client = $this->client([
            self::token(),
            self::resource('consulta-extrato-response.json'),
            self::token('token-2'),
            self::resource('consulta-saldo-response.json'),
        ]);

        $this->assertNotSame([], $client->consultarExtrato(new ConsultaExtratoRequest(12, 2026, 123))->transacoes);
        $this->assertSame('4302.49', $client->consultarSaldo(123)->saldo);
        // cada escopo tem o seu token
        $this->assertStringContainsString('scope=cco_extrato', $this->requests[0]['options']['body']);
        $this->assertStringContainsString('scope=cco_saldo', $this->requests[2]['options']['body']);
        $this->assertContains('Authorization: Bearer token-2', $this->requests[3]['options']['headers']);
    }

    public function testWebhooksDosBoletos(): void
    {
        $client = $this->client([
            self::token(),
            self::resource('consultar-webhooks-response.json'),
            self::token(),
            self::json(['resultado' => ['idWebhook' => 1234]], 201),
            self::token(),
            new MockResponse('', ['http_code' => 204]),
        ]);

        $this->assertSame(4, $client->consultarWebhooksBoletos(TipoMovimentoWebhook::PAGAMENTO)[0]->idWebhook);
        $id = $client->cadastrarWebhookBoletos(new CadastrarWebhookRequest('https://example.com/a'));
        $this->assertSame(1234, $id);
        $client->atualizarWebhookBoletos(new AtualizarWebhookRequest($id, 'https://example.com/b'));

        $this->assertSame(self::COBRANCA . '/webhooks?codigoTipoMovimento=7', $this->requests[1]['url']);
        $this->assertSame(self::COBRANCA . '/webhooks/1234', $this->requests[5]['url']);
    }

    public function testWebhookDoPix(): void
    {
        $client = $this->client([
            self::token(),
            self::json(['title' => 'Webhook não encontrado'], 404),
            self::json(['webhookUrl' => 'https://example.com/a', 'chave' => 'a@b.c']),
            self::json([], 403),
            self::token(),
            new MockResponse('', ['http_code' => 200]),
        ]);

        $this->assertNull($client->consultarWebhookPix('a@b.c'));
        $this->assertSame('https://example.com/a', $client->consultarWebhookPix('a@b.c'));
        $this->assertSame(403, $this->errorOf(static fn () => $client->consultarWebhookPix('a@b.c'))->statusCode);
        $client->configurarWebhookPix('a@b.c', 'https://example.com/b');

        $this->assertSame(self::PIX . '/webhook/a%40b.c', $this->requests[5]['url']);
        $this->assertSame(['webhookUrl' => 'https://example.com/b'], $this->sent(5));
    }

    public function testOsTokensSaoCompartilhadosEntreClientes(): void
    {
        $saldo = static fn (): MockResponse => self::resource('consulta-saldo-response.json');

        $this->client([self::token(), $saldo()])->consultarSaldo(1);
        $this->client([$saldo()])->consultarSaldo(1);

        $this->assertCount(3, $this->requests);
    }

    public function testUmTokenRecusadoETrocadoUmaVez(): void
    {
        $denied = static fn (): MockResponse => new MockResponse('', ['http_code' => 401]);
        $client = $this->client([
            self::token(),
            $denied(),
            self::token('token-2'),
            self::resource('consulta-saldo-response.json'),
            $denied(),
            self::token('token-3'),
            $denied(),
        ]);

        $client->consultarSaldo(1);
        $this->assertContains('Authorization: Bearer token-2', $this->requests[3]['options']['headers']);

        $this->assertSame(401, $this->errorOf(static fn () => $client->consultarSaldo(1))->statusCode);
        $this->assertCount(7, $this->requests);
    }

    public function testSandbox(): void
    {
        $denied = new MockResponse('', ['http_code' => 401]);
        $client = $this->client(
            [self::resource('consulta-saldo-response.json'), $denied],
            Credenciais::sandbox('client-sandbox', 'token-sandbox'),
        );

        $client->consultarSaldo(1);
        $request = $this->requests[0];
        $this->assertStringStartsWith('https://sandbox.sicoob.com.br/', $request['url']);
        $this->assertContains('Authorization: Bearer token-sandbox', $request['options']['headers']);
        $this->assertEmpty($request['options']['local_cert'] ?? null);

        // o token é fixo: não há outro para tentar
        $this->assertSame(401, $this->errorOf(static fn () => $client->consultarSaldo(1))->statusCode);
        $this->assertCount(2, $this->requests);
    }

    public function testUmaRecusa(): void
    {
        $client = $this->client([self::token(), self::json(['mensagens' => [['mensagem' => 'CEP inválido']]], 400)]);

        $e = $this->errorOf(static fn () => $client->incluirBoleto(new Boleto()));

        $this->assertInstanceOf(SicoobException::class, $e);
        $this->assertSame('Sicoob: CEP inválido', $e->getMessage());
        $this->assertFalse($e->isUncertain);
    }

    public function testSemConfirmacaoOBoletoPodeTerSidoIncluido(): void
    {
        $answers = [
            'Sicoob: sem resposta: timeout' => new MockResponse('', ['error' => 'timeout']),
            'Sicoob: HTTP 502' => new MockResponse('', ['http_code' => 502]),
            'Sicoob: a resposta não tem o formato esperado' => new MockResponse('<html>'),
            'Sicoob: a resposta não tem o boleto' => self::json(['resultado' => null, 'mensagens' => []]),
        ];
        foreach ($answers as $message => $answer) {
            $client = $this->client([self::token(), $answer]);
            $this->tokens = new InMemoryTokenStore();

            $e = $this->errorOf(static fn () => $client->incluirBoleto(new Boleto()));

            $this->assertSame($message, $e->getMessage());
            $this->assertTrue($e->isUncertain, $message);
        }
    }

    public function testSemTokenNadaFoiPedido(): void
    {
        $answers = [
            'Sicoob: sem resposta: timeout' => new MockResponse('', ['error' => 'timeout']),
            'Sicoob: HTTP 503' => new MockResponse('', ['http_code' => 503]),
            'Sicoob: a resposta não tem o token de acesso' => self::json(['token_type' => 'Bearer']),
            'Sicoob: a resposta não é um JSON válido' => new MockResponse('<html>'),
        ];
        foreach ($answers as $message => $answer) {
            $client = $this->client([$answer]);

            $e = $this->errorOf(static fn () => $client->incluirBoleto(new Boleto()));

            $this->assertSame($message, $e->getMessage());
            $this->assertFalse($e->isUncertain, $message);
        }

        $client = $this->client([self::json(['error' => 'x', 'error_description' => 'Invalid scopes'], 400)]);
        $e = $this->errorOf(static fn () => $client->incluirBoleto(new Boleto()));
        $this->assertInstanceOf(SicoobException::class, $e);
        $this->assertSame('Sicoob: Invalid scopes', $e->getMessage());
        $this->assertSame(self::TOKEN_URL, $e->getUrl());
    }

    /** @param list<MockResponse> $responses */
    private function client(array $responses, ?Credenciais $credenciais = null): SicoobClient
    {
        return new SicoobClient(
            $this->httpClient($responses),
            $credenciais ?? Credenciais::producao('client-1', '/app.pem', '/app.key'),
            $this->tokens,
        );
    }

    private function errorOf(callable $call): ApiException
    {
        try {
            $call();
        } catch (ApiException $e) {
            return $e;
        }
        $this->fail('Sem erro');
    }

    private static function token(string $token = 'token-1'): MockResponse
    {
        return self::json(['access_token' => $token, 'expires_in' => 300, 'token_type' => 'Bearer']);
    }

    private static function resource(string $name): MockResponse
    {
        return new MockResponse(TestUtils::readResource($name));
    }
}
