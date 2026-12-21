## A exportação do extrato parou no meio

O financeiro precisa de um extrato mensal completo. Uma exportação pequena funciona, mas carregar todos os dados antes de escrever gasta mais memória e torna uma interrupção cara. A regra: o financeiro só pode ler um extrato completo; um arquivo parcial nunca pode aparecer com o nome final.

## Nenhum arquivo, um arquivo parcial ou o último completo?

Escrever direto no nome final é a exportação progressiva mais simples, e parece funcionar até a exportação parar no meio. Preveja o que uma exportação cancelada deve deixar para trás, e quantas linhas da origem cada estratégia lê antes de escrever a primeira linha de saída.

## Rode as exportações

Use PHP 8.4+, Composer 2, curl e tar. O verificador gera CSVs fictícios com 5.000 e 50.000 linhas, inclusive com aspas e texto UTF-8.

```sh
(
  set -eu
  revision=7660e042e376ba2c1e394719c91242725e9e5ab6
  work=$(mktemp -d)
  curl -fL "https://codeload.github.com/KaririCode-PHP/examples/tar.gz/$revision" -o "$work/examples.tar.gz"
  mkdir "$work/examples"
  tar -xzf "$work/examples.tar.gz" -C "$work/examples" --strip-components=1
  cd "$work/examples/labs/statement-streaming"
  composer install --no-interaction --no-plugins --no-scripts
  composer test
)
```

Os dois caminhos leem pelo `CsvSource` do DataFlow, escrevem NDJSON na ordem da origem e precisam bater com um checksum calculado de forma independente. Compare a saída com a [execução de amostra](https://github.com/KaririCode-PHP/examples/blob/7660e042e376ba2c1e394719c91242725e9e5ab6/labs/statement-streaming/observations-sample.jsonl):

| Política | Linhas lidas antes da primeira linha de saída | Escritas no nome final |
| --- | ---: | --- |
| Materializar todos os registros | Todas as linhas | Uma, depois que o arquivo temporário está completo |
| Consumir o cursor conforme a necessidade | 1 linha | Uma, depois que o arquivo temporário está completo |

Na execução cancelada, um consumidor lento para depois de 37 linhas escritas. O produtor leu a linha 38 para conferir o limite, não o resto do arquivo. O último arquivo completo continua visível e o temporário é removido; uma linha malformada depois de uma válida segue a mesma limpeza. A execução de amostra também registra o pico de bytes gerenciados pelo PHP acima da linha de base de cada caso: cerca de 2,6 MB contra 117 KB com 5.000 linhas, e 25,9 MB contra 16 KB com 50.000. O contador é zerado a cada caso no mesmo processo, então casos anteriores podem ter carregado classes, e não é RSS. O [workflow de CI](https://github.com/KaririCode-PHP/examples/blob/7660e042e376ba2c1e394719c91242725e9e5ab6/.github/workflows/statement-streaming.yml) roda o mesmo ponto de entrada.

## Onde a exportação publica

A única diferença entre as duas políticas é uma linha da [exportação](https://github.com/KaririCode-PHP/examples/blob/7660e042e376ba2c1e394719c91242725e9e5ab6/labs/statement-streaming/StatementExport.php):

```php
$inputRows = $materialize ? iterator_to_array($rows, false) : $rows;
```

O [mesmo método](https://github.com/KaririCode-PHP/examples/blob/7660e042e376ba2c1e394719c91242725e9e5ab6/labs/statement-streaming/StatementExport.php) só publica depois que o arquivo temporário fecha sem erro:

```php
$closed = fclose($handle);
$handle = null;
if (!$closed || !rename($stage, $destination)) {
    throw new RuntimeException('Cannot publish the completed statement.');
}
```

O bloco `finally` fecha o arquivo e apaga o temporário quando algo falha ou o consumidor cancela. O [CsvSource](https://github.com/KaririCode-PHP/dataflow/blob/b34bd5ce87851a8b6fe33e57d18eb01d3bf51335/src/Core/Source/CsvSource.php) lê uma linha por vez com um generator e marca as linhas malformadas; a aplicação cuida da projeção, da verificação de cancelamento, do arquivo temporário e da decisão de publicar. Uma origem preguiçosa não limita a memória de uma aplicação que chama `iterator_to_array()` sobre toda a saída.

## Decida o que uma exportação cancelada deixa

As duas políticas produziram os mesmos checksums com 5.000 e 50.000 linhas. O cursor escreveu a primeira linha depois de ler uma; a exportação cancelada manteve o arquivo anterior e removeu o temporário; a linha malformada nunca foi publicada. Se os leitores só podem ver extratos completos, leia do cursor para um arquivo temporário ao lado e publique com `rename()` depois de um fechamento sem erro. Tempo de execução, vazão, RSS, contrapressão de rede, memória constante em geral e falha de processo ou de máquina não foram medidos. O rename depende de um sistema de arquivos local e de um único escritor.

Duas exportações começam o mesmo mês ao mesmo tempo. Quem decide qual arquivo completo vence, e como uma nova tentativa ficaria sabendo? Este laboratório deixa a coordenação entre publicadores de fora.
