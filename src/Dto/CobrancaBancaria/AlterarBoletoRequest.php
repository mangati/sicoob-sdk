<?php

declare(strict_types=1);

namespace Mangati\Sicoob\Dto\CobrancaBancaria;

final class AlterarBoletoRequest
{
    public function __construct(
        public readonly int $nossoNumero,
        public readonly int $numeroCliente,
        public readonly int $codigoModalidade,
        public readonly AlteracaoBoleto $alteracao,
    ) {
    }
}
