<?php

declare(strict_types=1);

namespace Mangati\Sicoob\Types\CobrancaBancaria;

/**
 * @author Rogerio Lino <rogeriolino@gmail.com>
 */
enum PeriodoMovimentoWebhook: int
{
    /** Movimento atual (D0) */
    case ATUAL = 1;
}
