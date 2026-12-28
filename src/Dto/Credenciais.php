<?php

declare(strict_types=1);

namespace Mangati\Sicoob\Dto;

use SensitiveParameter;

/** As credenciais do aplicativo criado no Sicoob Developers. */
final class Credenciais
{
    private function __construct(
        public readonly string $clientId,
        public readonly ?string $certificado,
        public readonly ?string $chavePrivada,
        #[SensitiveParameter]
        public readonly ?string $sandboxAccessToken,
    ) {
    }

    /**
     * @param string $certificado caminho do certificado digital (PEM)
     * @param string $chavePrivada caminho da chave privada (PEM)
     */
    public static function producao(string $clientId, string $certificado, string $chavePrivada): self
    {
        return new self($clientId, $certificado, $chavePrivada, null);
    }

    /**
     * O client id e o token fixos do sandbox, que só devolve exemplos.
     *
     * @see https://developers.sicoob.com.br/portal/sandbox
     */
    public static function sandbox(string $clientId, #[SensitiveParameter] string $accessToken): self
    {
        return new self($clientId, null, null, $accessToken);
    }

    public function isSandbox(): bool
    {
        return null !== $this->sandboxAccessToken;
    }
}
