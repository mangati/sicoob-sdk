<?php

declare(strict_types=1);

namespace Mangati\Sicoob\Dto\CobrancaBancaria;

use Mangati\Sicoob\Model\CobrancaBancaria\Pagador;

final class AlterarPagadorRequest
{
    public function __construct(
        public readonly int $numeroCliente,
        public readonly Pagador $pagador,
    ) {
    }
}
