<?php

declare(strict_types=1);

namespace Mangati\Sicoob\Tests;

use Mangati\Financial\Exception\ApiException;
use Mangati\Sicoob\Exception\SicoobException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class SicoobExceptionTest extends TestCase
{
    private const URL = 'https://api.sicoob.com.br/x';

    #[DataProvider('answers')]
    public function testTheMessageTellsTheReason(int $status, string $body, string $message, bool $isUncertain): void
    {
        $exception = new SicoobException(self::URL, $status, $body);

        $this->assertInstanceOf(ApiException::class, $exception);
        $this->assertSame($message, $exception->getMessage());
        $this->assertSame($isUncertain, $exception->isUncertain);
        $this->assertSame([self::URL, $status, $body], [
            $exception->getUrl(),
            $exception->getStatusCode(),
            $exception->getBody(),
        ]);
    }

    /** @return iterable<string, array{int, string, string, bool}> */
    public static function answers(): iterable
    {
        $messages = '{"mensagens":[{"mensagem":"Título já baixado","codigo":"4001"},{"mensagem":"Outra"}]}';
        yield 'cobrança' => [400, $messages, 'Sicoob: Título já baixado; Outra', false];
        yield 'pix' => [404, '{"title":"Não encontrado","detail":"Sem webhook"}', 'Sicoob: Sem webhook', false];
        yield 'title only' => [404, '{"title":"Não encontrado"}', 'Sicoob: Não encontrado', false];
        yield 'unknown body stays out' => [400, '{"cpf":"12345678909"}', 'Sicoob: HTTP 400', false];
        yield 'server error' => [502, '<html>', 'Sicoob: HTTP 502', true];
        yield 'unexpected success' => [204, '', 'Sicoob: HTTP 204', true];
    }
}
