<?php

declare(strict_types=1);

namespace Mangati\Sicoob\Dto\Pix;

use Symfony\Component\Serializer\Attribute\Ignore;

/**
 * O Sicoob acrescenta /pix à URL ao notificar.
 *
 * @author Rogerio Lino <rogeriolino@gmail.com>
 */
final class ConfigurarWebhookRequest
{
    public function __construct(
        #[Ignore]
        public readonly string $chave,
        public readonly string $webhookUrl,
    ) {
    }
}
