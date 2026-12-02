# feat: Reserva (dinheiro guardado para não gastar)

Entregue em 2026-11-30.

## Regra

Novo meio de pagamento **`Reserva`** (vocabulário `mov_meio`, protegido). A movimentação com
Reserva é **transferência** entre o saldo e a reserva, não renda nem gasto:

- `Reserva + Entrada` **guarda**: tira o valor do saldo e põe na reserva.
- `Reserva + Saida` **resgata**: tira o valor da reserva e devolve ao saldo.

Fica fora de entradas, saídas, consumo, donut, fluxo, faturas, recorrências, compromissos e sinais.
Mexe só no saldo (e no saldo acumulado/mínimo) e no saldo da reserva. Data futura só conta quando a
data chegar, igual ao saldo. O atalho do celular só precisa oferecer o meio "Reserva": o payload do
webhook não muda.

## O que mudou

1. **Vocabulário.** `Dominios::PADRAO` ganhou `Reserva` (protegido). A migration
   `2026_11_30_000100_semear_meio_reserva` cria o valor nas instâncias existentes (só ele; não usa
   `semear`, que recriaria padrões apagados pelo usuário).
2. **`SaldoService`.** `sinal()` inverte para a Reserva (guardar −1, resgatar +1); novo
   `saldoReserva($antesDe)`.
3. **`ConsultarMes` / RPC `lifeos-movimentacoes` (query).** Campo aditivo `reserva_abertura`
   (saldo da reserva antes do dia 1). Contrato antigo intacto.
4. **`ResumoFinanceiroService` (MCP `resumo_financeiro`).** `isEntrada`/`isSaida` ignoram a Reserva;
   `variacao_mes`, `saldo_minimo` e os lançamentos futuros da projeção aplicam o efeito no saldo.
   Novos campos: `meses[].reserva` (`saldo_abertura`, `guardado`, `resgatado`, `saldo`),
   `comparativo[].reserva` e `reserva` na raiz (`saldo` hoje, `agendado`, `ultimas`). Na
   `lista_movimentacoes`, a `marca` vem `reserva_guardar` / `reserva_resgatar` e a `direcao` é a crua.
5. **Descrições das tools MCP** (`resumo_financeiro`, `create_movimentacao`, `search_movimentacoes`)
   explicam a regra; `tests/Fixtures/mcp/tools-list.reference.json` atualizado (descrições e o enum
   de meios com Reserva).
6. **Front.** `financas.js`/`financas.html`: card **Reserva** abaixo dos KPIs (na reserva, antes do
   mês, guardado e resgatado no mês, lista do mês), ⇄ nas linhas de reserva da tabela, seção no
   "Como funciona", CSV com o líquido da reserva, `CACHE_V` 3. `lifeos.js`/`lifeos.html` (hub): card
   Reserva no bento de Finanças, saldo e gráfico com a reserva, `HUB_CACHE_V` 6 e
   `FINANCAS_CACHE_V` 3. Cache-busting `?v=20261130a` nos dois scripts.

## Testes

- `FinancasContratoTest`: saldo e reserva com guardar/resgatar; criação via tela e webhook;
  `reserva_abertura` na query.
- `ResumoFinanceiroParidadeTest`: cenário próprio da Reserva (fora de entradas/saídas/consumo,
  saldo, marca, agendado, futuros). A paridade com o TypeScript remove os campos `reserva` antes
  de comparar (o TS não conhece o meio; o fixture não tem reserva).
- QA visual no modo mock (desktop e mobile) de `financas.html` e `lifeos.html`, sem rolagem horizontal.

## Ressalvas

- O teste de paridade com o TypeScript não cobre a Reserva (por definição); o cenário novo cobre.
- `index.html` (apresentação) continua com as 4 regras; a Reserva não entrou lá.
- A skill `analise-financeira-lifeos` (Claude) foi ajustada na cópia local sincronizada; a fonte
  no claude.ai precisa da mesma mudança para não ser sobrescrita no próximo sync.
