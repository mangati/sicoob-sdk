<?php

declare(strict_types=1);

namespace Mangati\Sicoob\Dto\CobrancaBancaria;

use Mangati\Sicoob\Model\CobrancaBancaria\Webhook;

/**
 * @author Rogerio Lino <rogeriolino@gmail.com>
 */
final class ConsultarWebhooksResponse
{
    /** @param Webhook[] $resultado */
    public function __construct(
        public readonly array $resultado = [],
    ) {
    }
}
