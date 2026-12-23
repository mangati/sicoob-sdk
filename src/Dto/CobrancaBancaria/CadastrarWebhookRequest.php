<?php

declare(strict_types=1);

namespace Mangati\Sicoob\Dto\CobrancaBancaria;

use Mangati\Sicoob\Types\CobrancaBancaria\PeriodoMovimentoWebhook;
use Mangati\Sicoob\Types\CobrancaBancaria\TipoMovimentoWebhook;

/**
 * @author Rogerio Lino <rogeriolino@gmail.com>
 */
final class CadastrarWebhookRequest
{
    public function __construct(
        public readonly string $url,
        public readonly TipoMovimentoWebhook $codigoTipoMovimento = TipoMovimentoWebhook::PAGAMENTO,
        public readonly PeriodoMovimentoWebhook $codigoPeriodoMovimento = PeriodoMovimentoWebhook::ATUAL,
        public readonly ?string $email = null,
    ) {
    }
}
