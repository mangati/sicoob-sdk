<?php

declare(strict_types=1);

namespace Mangati\Sicoob\Types\CobrancaBancaria;

/** Os valores de Boleto::$tipoJurosMora. */
enum TipoJurosMora: int
{
    case VALOR_POR_DIA = 1;
    case TAXA_MENSAL = 2;
    case ISENTO = 3;
}
