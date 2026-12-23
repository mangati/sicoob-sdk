<?php

declare(strict_types=1);

namespace Mangati\Sicoob\Dto\Pix;

/**
 * @author Rogerio Lino <rogeriolino@gmail.com>
 */
final class ConsultarWebhookResponse
{
    public function __construct(
        public readonly ?string $webhookUrl = null,
        public readonly ?string $chave = null,
    ) {
    }
}
