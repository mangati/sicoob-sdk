<?php

declare(strict_types=1);

namespace Mangati\Sicoob\Dto\CobrancaBancaria;

use Symfony\Component\Serializer\Attribute\Ignore;

/**
 * @author Rogerio Lino <rogeriolino@gmail.com>
 */
final class AtualizarWebhookRequest
{
    public function __construct(
        #[Ignore]
        public readonly int $idWebhook,
        public readonly string $url,
        public readonly ?string $email = null,
    ) {
    }
}
