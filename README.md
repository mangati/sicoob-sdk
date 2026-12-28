# Sicoob SDK

> Este repositório é só para publicação. O código fica em [mangati/financial-sdk](https://github.com/mangati/financial-sdk): abra issues e pull requests lá.

## Uso

```php
use Mangati\Sicoob\Dto\CobrancaBancaria\ConsultaBoletoRequest;
use Mangati\Sicoob\Dto\Credenciais;
use Mangati\Sicoob\Model\CobrancaBancaria\Boleto;
use Mangati\Sicoob\SicoobClient;
use Symfony\Component\HttpClient\HttpClient;

$sicoob = new SicoobClient(
    HttpClient::create(),
    Credenciais::producao($clientId, 'caminho/certificado.pem', 'caminho/chave.pem'),
);

$boleto = $sicoob->incluirBoleto(new Boleto(/* ... */));
$boleto = $sicoob->consultarBoleto(new ConsultaBoletoRequest(
    numeroCliente: $numeroCliente,
    codigoModalidade: 1,
    nossoNumero: $boleto->nossoNumero,
));
```

A API aceita uma alteração do boleto por requisição:

```php
use Mangati\Sicoob\Dto\CobrancaBancaria\AlteracaoBoleto;
use Mangati\Sicoob\Dto\CobrancaBancaria\AlterarBoletoRequest;

$sicoob->alterarBoleto(new AlterarBoletoRequest(
    nossoNumero: $boleto->nossoNumero,
    numeroCliente: $numeroCliente,
    codigoModalidade: 1,
    alteracao: AlteracaoBoleto::vencimento(new DateTimeImmutable('2027-01-20')),
));
```

| API | Métodos |
|---|---|
| Boleto | `incluirBoleto`, `consultarBoleto`, `segundaViaBoleto`, `alterarBoleto`, `alterarPagador`, `baixarBoleto` |
| Pix | `criarCobrancaPix`, `consultarPix` |
| Conta corrente | `consultarExtrato`, `consultarSaldo` |
| Webhooks | `cadastrarWebhookBoletos`, `consultarWebhooksBoletos`, `atualizarWebhookBoletos`, `configurarWebhookPix`, `consultarWebhookPix` |

O cliente pede o token de cada operação, só com o escopo dela, e o reaproveita enquanto vale. Os tokens ficam em memória; para compartilhá-los entre processos, passe um `Mangati\Financial\Token\TokenStoreInterface`.

No sandbox, que só devolve exemplos, use o client id e o token do [portal](https://developers.sicoob.com.br/portal/sandbox):

```php
$sicoob = new SicoobClient(HttpClient::create(), Credenciais::sandbox($clientId, $accessToken));
```

### Erros

Todo erro é uma `Mangati\Financial\Exception\ApiException`, também quando o Sicoob não responde. As recusas são `SicoobException`, que a estende.

```php
use Mangati\Financial\Exception\ApiException;

try {
    $sicoob->baixarBoleto($request);
} catch (ApiException $e) {
    $e->getMessage();   // "Sicoob: Título já baixado"
    $e->statusCode;     // 400; null quando não houve resposta
    $e->isUncertain;    // o Sicoob pode ter feito o que foi pedido: consulte antes de tentar de novo
    $e->body;           // o corpo da resposta; pode ter dados pessoais, cuidado com os logs
}
```

## Um cliente por API

Os clientes anteriores continuam disponíveis e são necessários para as movimentações de boletos. Com eles, você pede e guarda o token.

### Configuração

```php
use Symfony\Component\HttpClient\HttpClient;
use Symfony\Component\HttpClient\HttpOptions;

$localCert = "path/to/cert.pem";
$localPk = "path/to/cert.key";

$options = new HttpOptions();
$options
    ->setLocalCert($localCert)
    ->setLocalPk($localPk);

$client = HttpClient::create(
    defaultOptions: $options->toArray(),
);

// pix
$sicoob = new SicoobPixClient($client);
// boleto
$sicoob = new SicoobCobrancaBancariaClient($client);
// conta corrente
$sicoob = new SicoobContaCorrenteClient($client);
```

### Autenticação

Produção:

```php
use Mangati\Sicoob\Dto\TokenRequest;
use Mangati\Sicoob\Types\TokenScope;

$response = $sicoob->token(new TokenRequest(
    clientId: $clientId,
    scopes: [ TokenScope::COBRANCA_BOLETOS_INCLUIR ],
));

print_r($response);
// output:
//
// Mangati\Sicoob\Dto\TokenResponse Object
// (
//   [token] => Mangati\Sicoob\Dto\AuthenticationToken Object
//     (
//       [clientId] => <client_id>
//       [tokenType] => Bearer
//       [accessToken] => <generated_token>
//       [expiresIn] => 300
//       [refreshExpiresIn] => 0
//       [scopes] => Array
//          (
//            [0] => Mangati\Sicoob\Types\TokenScope Enum:string
//              (
//                [name] => COBRANCA_BOLETOS_INCLUIR
//                [value] => boletos_inclusao
//              )
//          )
//       [isSandbox] => false
//     )
// )
```

Sandbox:

```php
use Mangati\Sicoob\SicoobCobrancaBancariaClient;
use Mangati\Sicoob\Dto\AuthenticationToken;

// Acesse https://developers.sicoob.com.br/portal/sandbox 
// para pegar o "Client ID" e o "Access Token (Bearer)"

/** @var AuthenticationToken */
$token = SicoobCobrancaBancariaClient::sandboxToken(
    clientId: '<sandbox-client-id>',
    accessToken: '<sandbox-access-token>',
);
```


### Cobrança Bancária - Boleto

```php
use Mangati\Sicoob\Dto\CobrancaBancaria\IncluirBoletoRequest;
use Mangati\Sicoob\Model\CobrancaBancaria\Boleto;

$auth = $sicoob->token(new TokenRequest(
    clientId: $clientId,
    scopes: [ TokenScope::COBRANCA_BOLETOS_INCLUIR ],
));

$response = $sicoob->incluirBoleto($auth->token, new IncluirBoletoRequest(
    boleto: new Boleto(),
));

/** @var Boleto */
$boleto = $response->resultado;

$base64Data = $boleto->pdfBoleto;
$nossoNumero = $boleto->nossoNumero;
```

### Cobrança Bancária - Movimentações

```php
use Mangati\Sicoob\Helper\CobrancaBancaria\MovimentacoesDownloader;
use Mangati\Sicoob\Model\CobrancaBancaria\Movimentacao;

$auth = $sicoob->token(new TokenRequest(
    clientId: $clientId,
    scopes: [ TokenScope::COBRANCA_BOLETOS_CONSULTAR ],
));

$downloader = new MovimentacoesDownloader($sicoob);

/** @var Generator<Movimentacao> */
$movimentacoes = $downloader->download(
    $token,
    $numeroCliente,
    $tipoMovimento,
    $dataInicial,
    $dataFinal
);

foreach ($movimentacoes as $movimentacao) {
    print_r($movimentacao);
    // Mangati\Sicoob\Model\CobrancaBancaria\Movimentacao Object
    // (
    //     [siglaMovimento] => ENTR
    //     [dataInicioMovimento] => DateTimeImmutable
    //     [dataFimMovimento] => DateTimeImmutable
    //     [numeroCliente] => 123456
    //     [numeroContrato] => 987654
    //     [modalidade] => 1
    //     [numeroTitulo] => 1004
    //     [seuNumero] => 100
    //     [dataVencimentoTitulo] => DateTimeImmutable
    //     [valorTitulo] => 150
    //     [codigoBarras] => 75600000000000000000000000000000000000000001
    //     [dataMovimentoEntrada] => DateTimeImmutable
    //     [dataEmissaoDocumento] => DateTimeImmutable
    //     [dataLimitePagamento] => DateTimeImmutable
    //     [numeroContaCorrente] => 102938
    //     [valorTarifaMovimento] => 0
    //     [numeroContratoCobranca] => 1234
    // )
}
```

### Erros

Uma recusa do Sicoob é uma `SicoobException`, que também é a `ApiException` comum a todos os [SDKs financeiros](https://github.com/mangati/financial-sdk):

```php
use Mangati\Sicoob\Exception\SicoobException;

try {
    $sicoob->baixarBoleto($token, $request);
} catch (SicoobException $e) {
    $e->getMessage();      // "Sicoob: Título já baixado"
    $e->getStatusCode();   // 400
    $e->isUncertain;       // o Sicoob pode ter feito o que foi pedido: consulte antes de tentar de novo
    $e->getBody();         // o corpo da resposta; pode ter dados pessoais, cuidado com os logs
}
```

Quando o Sicoob não responde, a exceção é a do HttpClient do Symfony.

### Webhooks

O Sicoob tem um webhook para o Pix, por chave, e outro para os boletos. O aplicativo precisa dos escopos de
webhook no Sicoob Developers, e a URL precisa ser https.

```php
use Mangati\Sicoob\Dto\CobrancaBancaria\AtualizarWebhookRequest;
use Mangati\Sicoob\Dto\CobrancaBancaria\CadastrarWebhookRequest;
use Mangati\Sicoob\Dto\CobrancaBancaria\ConsultarWebhooksRequest;
use Mangati\Sicoob\Dto\Pix\ConfigurarWebhookRequest;

// Pix (TokenScope::PIX_WEBHOOK_WRITE): cadastra ou troca a URL da chave
$pix->configurarWebhook($token, new ConfigurarWebhookRequest($chavePix, $url));

// boletos (TokenScope::COBRANCA_BOLETOS_WEBHOOKS_INCLUIR, _CONSULTAR e _ALTERAR)
$cobranca->cadastrarWebhook($token, new CadastrarWebhookRequest($url));
$webhooks = $cobranca->consultarWebhooks($token, new ConsultarWebhooksRequest())->resultado;
$cobranca->atualizarWebhook($token, new AtualizarWebhookRequest($webhooks[0]->idWebhook, $novaUrl));
```
