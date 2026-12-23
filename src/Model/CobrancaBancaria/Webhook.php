<?php

declare(strict_types=1);

namespace Mangati\Sicoob\Model\CobrancaBancaria;

/**
 * URL notificada pelo Sicoob. codigoSituacao: 1 - Aguardando validação, 2 - Validado com sucesso, 3 - Inativo.
 *
 * @author Rogerio Lino <rogeriolino@gmail.com>
 */
final class Webhook
{
    public function __construct(
        public readonly int $idWebhook,
        public readonly string $url,
        public readonly int $codigoTipoMovimento,
        public readonly int $codigoSituacao,
        public readonly ?string $descricaoSituacao = null,
        public readonly ?string $email = null,
        public readonly ?string $descricaoMotivoInativacao = null,
    ) {
    }
}
