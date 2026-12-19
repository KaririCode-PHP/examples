## O importador parou no meio da conciliação

O financeiro recebe um relatório fictício em BRL com seis registros. Alguns batem com os pedidos; outros vão para revisão. O processo para sem imprimir o resultado. **Antes de avançar no diagrama, faça sua previsão:** você começaria do zero, pularia o segundo bloco ou consultaria o último checkpoint confirmado?

| Onde o processo para | O que ficou gravado antes da retomada | O que a próxima execução faz |
| --- | --- | --- |
| B02: antes do commit do segundo bloco | Registros até a posição 2, cursor 2, sem saída | Relê o segundo bloco e termina na posição 6. |
| B03: depois do commit do segundo bloco, antes da saída | Registros até a posição 4, cursor 4, sem saída | Continua após a posição 4 e termina na posição 6. |

O cursor conta posições do arquivo, inclusive linhas repetidas. Não conta pagamentos. Nos dois casos o processo fica em silêncio; o estado confirmado no banco é diferente.

## Reproduza sem clonar o repositório

Use curl, tar, PHP 8.4+, PDO SQLite e Composer 2. Os testes que interrompem processos exigem Linux/POSIX. Cada execução cria uma pasta nova e um banco descartável.

```sh
(
  set -eu
  revision=e4376546a7af4b9f7edd2152283f5bdd49948391
  work=$(mktemp -d)
  curl -fL "https://codeload.github.com/KaririCode-PHP/examples/tar.gz/$revision" -o "$work/examples.tar.gz"
  mkdir "$work/examples"
  tar -xzf "$work/examples.tar.gz" -C "$work/examples" --strip-components=1
  cd "$work/examples/field-guide/labs/settlement-reconciliation"
  composer install --no-interaction --no-plugins --no-scripts
  php cli.php init recon.sqlite
  php cli.php run recon.sqlite BATCH-01 fixtures/settlement.csv
  php cli.php inspect recon.sqlite BATCH-01
  php cli.php run recon.sqlite BATCH-01 fixtures/settlement.csv
  php cli.php run recon.sqlite BATCH-02 fixtures/overlap.csv
  composer test
)
```

O primeiro relatório tem cinco entradas distintas e uma repetida. Contadas uma só vez, são **R$ 476,50 líquidos**: **R$ 146,00** conferidos e **R$ 330,50** para revisão. Repetir o mesmo lote devolve o mesmo relatório, sem somar R$ 476,50 de novo. O segundo arquivo repete E-04 e inclui E-06; só E-06 entra no total novo, com R$ 24,00 líquidos. São valores da massa de teste, não saldo bancário.

## O leitor entende o CSV; o banco decide o que ficou

O `CsvSource` do KaririCode DataFlow 8.1.0 lê uma cópia temporária. A aplicação vincula o lote ao hash do arquivo e grava as decisões e o cursor na mesma transação SQLite. Veja o trecho da [transação real](https://github.com/KaririCode-PHP/examples/blob/e4376546a7af4b9f7edd2152283f5bdd49948391/field-guide/labs/settlement-reconciliation//src/Reconcile.php):

```php
$start = $this->checkpoint($id, $report);
$end = min($start + self::CHUNK, count($report->entries));
for ($i = $start; $i < $end; ++$i) {
    $this->record($id, $i + 1, $report->entries[$i]);
}
if ($end > $start) {
    $this->query('UPDATE batches SET checkpoint = ? WHERE id = ?', [$end, $id]);
    $this->signal('before_commit', $end);
}
$this->db->exec('COMMIT');
```

No [controle negativo](https://github.com/KaririCode-PHP/examples/blob/e4376546a7af4b9f7edd2152283f5bdd49948391/field-guide/labs/settlement-reconciliation//evidence/negative-control.log), separar essas escritas deixou registros gravados à frente do cursor. O teste detectou o problema. Compare as duas interrupções nos [resultados brutos](https://github.com/KaririCode-PHP/examples/blob/e4376546a7af4b9f7edd2152283f5bdd49948391/field-guide/labs/settlement-reconciliation//evidence/results.jsonl) e confira o [contrato congelado](https://github.com/KaririCode-PHP/examples/blob/e4376546a7af4b9f7edd2152283f5bdd49948391/field-guide/labs/settlement-reconciliation//contract.json).

**Mude uma condição:** o provedor corrige um valor, mas mantém a identidade da entrada. Isso é só um reenvio? Não. O laboratório rejeita bytes diferentes sob o mesmo lote e desfaz o bloco atual se uma identidade conhecida vier com outros valores. Os commits anteriores ficam. Como registrar uma correção sem apagar a evidência original é outra decisão.

**Escopo:** CSV fictício e limitado, SQLite local e dois pontos de interrupção observados. Não medimos desempenho nem testamos formatos reais de provedores, extrato bancário, lançamentos, múltiplas contas ou moedas, execução distribuída ou perda de máquina/disco. A animação explica a evidência; não executa PHP.
