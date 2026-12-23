<?php

declare(strict_types=1);

namespace Mangati\Sicoob\Dto\Pix;

use Symfony\Component\Serializer\Attribute\Ignore;

/**
 * @author Rogerio Lino <rogeriolino@gmail.com>
 */
final class ConsultarWebhookRequest
{
    public function __construct(
        #[Ignore]
        public readonly string $chave,
    ) {
    }
}
