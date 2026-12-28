<?php

declare(strict_types=1);

namespace Mangati\Sicoob\Types\CobrancaBancaria;

/** Os valores de Boleto::$tipoMulta. */
enum TipoMulta: int
{
    case ISENTO = 0;
    case VALOR_FIXO = 1;
    case PERCENTUAL = 2;
}
