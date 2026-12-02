<?php

declare(strict_types=1);

use Modules\Core\Support\Mcp\Json;
use Modules\Financas\Services\ResumoFinanceiroService;

/*
| Paridade com o TypeScript original: o fixture traz as movimentações e, para cada
| cenário, a saída que o código de hoje (Node) produziu. O PHP precisa dar o mesmo
| texto, centavo a centavo.
*/

const MEIOS_PADRAO = ['Crédito', 'Débito', 'Pix', 'Vale', 'Boleto'];

function fixtureResumo(): array
{
    return json_decode(file_get_contents(__DIR__.'/../Fixtures/resumo-financeiro/fixture.json'), true, 512, JSON_THROW_ON_ERROR);
}

/** Replica o miolo de handleResumoFinanceiro com os dados em memória. */
function gerarResumo(array $movs, array $cenario): string
{
    $args = $cenario['args'];
    $hoje = $cenario['hoje'];
    $mesHoje = substr($hoje, 0, 7);
    $proximo = function (string $ym): string {
        [$y, $m] = array_map('intval', explode('-', $ym));

        return $m === 12 ? ($y + 1).'-01' : $y.'-'.str_pad((string) ($m + 1), 2, '0', STR_PAD_LEFT);
    };

    $de = (string) ($args['de'] ?? $args['mes'] ?? $mesHoje);
    $ate = (string) ($args['ate'] ?? $args['mes'] ?? $de);
    $incluir = ($args['incluir_movimentacoes'] ?? false) === true;
    $meses = [];
    for ($ym = $de; strcmp($ym, $ate) <= 0; $ym = $proximo($ym)) {
        $meses[] = $ym;
    }
    $limite = $proximo($proximo($proximo(strcmp($ate, $mesHoje) > 0 ? $ate : $mesHoje))).'-01';

    $todas = [];
    foreach ($movs as $i => $m) {
        if (strcmp($m['date'], $limite) < 0) {
            $todas[] = [...$m, '_i' => $i, 'valor' => (float) $m['valor']];
        }
    }

    $aberturas = [];
    foreach (array_unique([...$meses, $mesHoje]) as $ym) {
        $c = 0;
        foreach ($movs as $m) {
            if (strcmp($m['date'], $ym.'-01') >= 0) {
                continue;
            }
            $v = (int) round($m['valor'] * 100);
            if (in_array('Entrada', $m['tipo'], true)) {
                $c += $v;
            } elseif (in_array('Saida', $m['tipo'], true) && ! in_array('Crédito', $m['tipo'], true)) {
                $c -= $v;
            }
        }
        $aberturas[$ym] = $c / 100;
    }

    $servico = new ResumoFinanceiroService($todas, $hoje, MEIOS_PADRAO, $cenario['cad']);

    return Json::pretty(semReserva($servico->gerar($meses, $aberturas, $incluir)));
}

/**
 * O TypeScript original não conhece a Reserva (meio criado depois da migração):
 * tira os campos `reserva` acrescentados pelo PHP antes de comparar. O fixture
 * não tem movimentação de reserva, então o resto precisa continuar idêntico.
 */
function semReserva(array $r): array
{
    unset($r['reserva']);
    foreach ($r['meses'] as $i => $m) {
        unset($r['meses'][$i]['reserva']);
    }
    foreach ($r['comparativo'] ?? [] as $i => $m) {
        unset($r['comparativo'][$i]['reserva']);
    }

    return $r;
}

it('paridade com o TypeScript: cenário {nome}', function (string $nome) {
    $fixture = fixtureResumo();
    $cenario = collect($fixture['cenarios'])->firstWhere('nome', $nome);

    $obtido = gerarResumo($fixture['movimentacoes'], $cenario);

    // Em caso de divergência, o diff do Pest aponta a primeira linha diferente.
    expect($obtido)->toBe($cenario['esperado']);
})->with(array_map(fn (array $c): string => $c['nome'], json_decode(file_get_contents(__DIR__.'/../Fixtures/resumo-financeiro/fixture.json'), true)['cenarios']));

it('reserva: é transferência, fica fora de entradas, saídas e consumo e só mexe no saldo', function () {
    $m = fn (int $i, string $nome, float $v, string $data, array $tipo): array => [
        '_i' => $i, 'id' => "m{$i}", 'name' => $nome, 'valor' => $v, 'date' => $data, 'tipo' => $tipo, 'created_at' => $data.'T12:00:00Z',
    ];
    $todas = [
        $m(0, 'Salário', 1000, '2026-08-05', ['Entrada', 'Pix']),
        $m(1, 'Reserva', 300, '2026-08-06', ['Entrada', 'Reserva']),
        $m(2, 'Mercado', 200, '2026-08-10', ['Saida', 'Pix']),
        $m(3, 'Reserva', 50, '2026-08-20', ['Saida', 'Reserva']),
        $m(4, 'Reserva', 100, '2026-08-28', ['Entrada', 'Reserva']), // agendado (hoje = 25/08)
    ];
    $servico = new ResumoFinanceiroService($todas, '2026-08-25', [...MEIOS_PADRAO, 'Reserva']);
    $r = $servico->gerar(['2026-08'], ['2026-08' => 0.0], true);
    $mes = $r['meses'][0];

    expect($mes['entradas'])->toBe(1000.0)
        ->and($mes['saidas_caixa'])->toBe(200.0)
        ->and($mes['saidas_com_credito'])->toBe(200.0)
        ->and($mes['consumo_mes'])->toBe(200.0)
        ->and($mes['variacao_mes'])->toBe(550.0)          // 1000 - 200 - 300 + 50
        ->and($mes['saldo'])->toBe(550.0)
        ->and($mes['reserva'])->toBe(['saldo_abertura' => 0.0, 'guardado' => 400.0, 'resgatado' => 50.0, 'saldo' => 250.0])
        ->and($r['reserva']['saldo'])->toBe(250.0)
        ->and($r['reserva']['agendado'])->toBe(100.0)
        ->and($r['reserva']['ultimas'][0]['operacao'])->toBe('guardar')
        ->and(array_column($mes['lista_movimentacoes']['linhas'], 6))->toBe([null, 'reserva_guardar', null, 'reserva_resgatar', 'reserva_guardar'])
        ->and(array_keys((array) $mes['saidas_por_meio']))->toBe(['Pix'])
        ->and($r['projecao']['composicao_saldo_inicial']['lancamentos_futuros_do_mes'])->toBe(-100.0);
});
