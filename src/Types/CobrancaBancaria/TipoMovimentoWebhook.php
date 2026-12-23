<?php

declare(strict_types=1);

namespace Mangati\Sicoob\Types\CobrancaBancaria;

/**
 * @author Rogerio Lino <rogeriolino@gmail.com>
 */
enum TipoMovimentoWebhook: int
{
    /** Pagamento (Baixa operacional) */
    case PAGAMENTO = 7;
}
