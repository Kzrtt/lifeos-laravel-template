<?php

declare(strict_types=1);

namespace Modules\Financas\Services;

use Modules\Financas\Models\Movimentacao;

/**
 * O saldo acumulado antes de uma data e o intervalo de meses com dados — as duas
 * RPCs de hoje (lifeos_saldo_abertura, lifeos_range) como métodos de Service.
 *
 * Soma com sinal por direção: Entrada soma; Saida subtrai, EXCETO se for
 * Crédito (a fatura é projetada à parte, não sai do caixa no mês). Reserva
 * inverte: guardar tira do saldo, resgatar devolve. Em centavos inteiros: nunca
 * ponto flutuante acumulando.
 */
final class SaldoService
{
    /** Meio que marca transferência entre saldo e reserva. */
    public const RESERVA = 'Reserva';

    public function saldoAbertura(string $antesDe): float
    {
        $centavos = 0;

        Movimentacao::query()->where('mov_date', '<', $antesDe)
            ->select(['mov_id', 'mov_valor', 'mov_tipo'])
            ->cursor()
            ->each(function (Movimentacao $m) use (&$centavos): void {
                $centavos += $this->sinal($m->mov_tipo) * (int) round(((float) $m->mov_valor) * 100);
            });

        return $centavos / 100;
    }

    /**
     * Mês (YYYY-MM) da primeira e da última movimentação, ou null sem dados.
     *
     * @return array{min: string, max: string}|null
     */
    public function intervalo(): ?array
    {
        $min = Movimentacao::query()->min('mov_date');
        $max = Movimentacao::query()->max('mov_date');

        return ($min === null || $max === null)
            ? null
            : ['min' => substr((string) $min, 0, 7), 'max' => substr((string) $max, 0, 7)];
    }

    /**
     * Saldo da reserva antes de uma data: guardado (Reserva + Entrada) menos
     * resgatado (Reserva + Saida). Em centavos inteiros, como o saldo.
     */
    public function saldoReserva(string $antesDe): float
    {
        $centavos = 0;

        Movimentacao::query()->where('mov_date', '<', $antesDe)
            ->select(['mov_id', 'mov_valor', 'mov_tipo'])
            ->cursor()
            ->each(function (Movimentacao $m) use (&$centavos): void {
                if (in_array(self::RESERVA, $m->mov_tipo, true)) {
                    // o que sai do saldo entra na reserva, e vice-versa
                    $centavos -= $this->sinal($m->mov_tipo) * (int) round(((float) $m->mov_valor) * 100);
                }
            });

        return $centavos / 100;
    }

    /**
     * Sinal da movimentação no SALDO. Reserva é transferência: guardar (Reserva +
     * Entrada) TIRA do saldo; resgatar (Reserva + Saida) DEVOLVE ao saldo.
     *
     * @param  list<string>  $tipo
     */
    public function sinal(array $tipo): int
    {
        return match (true) {
            in_array(self::RESERVA, $tipo, true) && in_array('Entrada', $tipo, true) => -1,
            in_array(self::RESERVA, $tipo, true) && in_array('Saida', $tipo, true) => 1,
            in_array('Entrada', $tipo, true) => 1,
            in_array('Saida', $tipo, true) && ! in_array('Crédito', $tipo, true) => -1,
            default => 0,
        };
    }
}
