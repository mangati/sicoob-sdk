<?php

declare(strict_types=1);

namespace Mangati\Sicoob\Types\Pix;

/** A modalidade da multa de uma cobrança Pix com vencimento, em JurosMulta. */
enum ModalidadeMulta: int
{
    case VALOR_FIXO = 1;
    case PERCENTUAL = 2;
}
