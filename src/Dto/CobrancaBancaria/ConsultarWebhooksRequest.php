<?php

declare(strict_types=1);

namespace Mangati\Sicoob\Dto\CobrancaBancaria;

use Mangati\Sicoob\Types\CobrancaBancaria\TipoMovimentoWebhook;

/**
 * @author Rogerio Lino <rogeriolino@gmail.com>
 */
final class ConsultarWebhooksRequest
{
    public function __construct(
        public readonly ?int $idWebhook = null,
        public readonly ?TipoMovimentoWebhook $codigoTipoMovimento = null,
    ) {
    }
}
