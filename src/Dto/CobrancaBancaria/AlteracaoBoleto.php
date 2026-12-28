<?php

declare(strict_types=1);

namespace Mangati\Sicoob\Dto\CobrancaBancaria;

use DateTimeInterface;
use Mangati\Sicoob\Types\CobrancaBancaria\TipoJurosMora;
use Mangati\Sicoob\Types\CobrancaBancaria\TipoMulta;

/** O que muda em um boleto já registrado: a API aceita uma alteração por requisição. */
final class AlteracaoBoleto
{
    private const DATE_FORMAT = 'Y-m-d';

    /** @param array<string, mixed> $dados */
    private function __construct(
        public readonly string $objeto,
        public readonly array $dados,
    ) {
    }

    public static function vencimento(DateTimeInterface $data): self
    {
        return new self('prorrogacaoVencimento', ['dataVencimento' => $data->format(self::DATE_FORMAT)]);
    }

    public static function limitePagamento(DateTimeInterface $data): self
    {
        return new self('prorrogacaoLimitePagamento', ['dataLimitePagamento' => $data->format(self::DATE_FORMAT)]);
    }

    /** @param string $valor decimal, como "10.50" */
    public static function valor(string $valor): self
    {
        return new self('valorNominal', ['valor' => (float) $valor]);
    }

    /** @param string $valor decimal, como "10.50" */
    public static function abatimento(string $valor): self
    {
        return new self('abatimento', ['valorAbatimento' => (float) $valor]);
    }

    /**
     * @param string|null $valor decimal: em reais ou percentual, conforme o tipo
     * @param DateTimeInterface|null $data maior que o vencimento
     */
    public static function multa(TipoMulta $tipo, ?string $valor = null, ?DateTimeInterface $data = null): self
    {
        return new self('multa', self::filled([
            'tipoMulta' => $tipo->value,
            'dataMulta' => $data?->format(self::DATE_FORMAT),
            'valorMulta' => null === $valor ? null : (float) $valor,
        ]));
    }

    /**
     * @param string|null $valor decimal: em reais ou percentual, conforme o tipo
     * @param DateTimeInterface|null $data maior que o vencimento
     */
    public static function jurosMora(TipoJurosMora $tipo, ?string $valor = null, ?DateTimeInterface $data = null): self
    {
        return new self('jurosMora', self::filled([
            'tipoJurosMora' => $tipo->value,
            'dataJurosMora' => $data?->format(self::DATE_FORMAT),
            'valorJurosMora' => null === $valor ? null : (float) $valor,
        ]));
    }

    public static function seuNumero(string $seuNumero, ?string $identificacaoBoletoEmpresa = null): self
    {
        return new self('seuNumero', self::filled([
            'seuNumero' => $seuNumero,
            'identificacaoBoletoEmpresa' => $identificacaoBoletoEmpresa,
        ]));
    }

    /** @param string $codigo a sigla, como "DM" ou "FAT" */
    public static function especieDocumento(string $codigo): self
    {
        return new self('especieDocumento', ['codigoEspecieDocumento' => $codigo]);
    }

    public static function pix(bool $utilizar): self
    {
        return new self('pix', ['utilizarPix' => $utilizar]);
    }

    /**
     * @param array<string, mixed> $dados
     * @return array<string, mixed>
     */
    private static function filled(array $dados): array
    {
        return array_filter($dados, static fn (mixed $valor): bool => null !== $valor);
    }
}
