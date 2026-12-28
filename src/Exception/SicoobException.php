<?php

declare(strict_types=1);

namespace Mangati\Sicoob\Exception;

use Mangati\Financial\Exception\ApiException;
use Mangati\Financial\Util\Data;

/**
 * O Sicoob recusou a requisição ou respondeu algo inesperado. O corpo da
 * resposta fica em getBody(), fora da mensagem: pode ter dados pessoais.
 *
 * @author Rogerio Lino <rogeriolino@gmail.com>
 */
final class SicoobException extends ApiException
{
    private const HTTP_REDIRECTION = 300;
    private const HTTP_SERVER_ERROR = 500;

    public function __construct(
        private readonly string $url,
        int $statusCode,
        ?string $body,
    ) {
        parent::__construct(
            'Sicoob',
            self::errorOf((string) $body) ?? 'HTTP ' . $statusCode,
            $statusCode,
            $body,
            // um sucesso inesperado também pode ter feito o que foi pedido
            isUncertain: $statusCode < self::HTTP_REDIRECTION || $statusCode >= self::HTTP_SERVER_ERROR,
        );
    }

    public function getUrl(): string
    {
        return $this->url;
    }

    public function getStatusCode(): int
    {
        return (int) $this->statusCode;
    }

    public function getBody(): ?string
    {
        return $this->body;
    }

    /** Cada API do Sicoob tem um formato: {mensagens: [{mensagem}]}, problem+json ou o erro do OAuth2. */
    private static function errorOf(string $body): ?string
    {
        $data = json_decode($body, true);
        if (!is_array($data)) {
            return null;
        }
        $messages = array_filter(array_map(
            static fn (mixed $item): ?string => is_array($item) ? Data::string($item, 'mensagem') : null,
            Data::object($data, 'mensagens'),
        ));

        return [] !== $messages
            ? implode('; ', $messages)
            : Data::string($data, 'detail')
                ?? Data::string($data, 'title')
                ?? Data::string($data, 'error_description');
    }
}
