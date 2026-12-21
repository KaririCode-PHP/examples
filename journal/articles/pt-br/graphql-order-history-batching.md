## Cinquenta pedidos não pedem cinquenta consultas

O atendimento abre o histórico de pedidos de um cliente. Cada pedido mostra o código de rastreio quando existe envio; vários pedidos compartilham o mesmo envio, e alguns não têm nenhum. A regra: a resposta precisa continuar exatamente igual, com os mesmos pedidos na mesma ordem, códigos repetidos nas linhas certas e `null` onde não há envio. O sintoma: a tela roda uma consulta de envio por pedido.

## Uma consulta por pedido ou um lote?

A consulta por pedido é o resolver óbvio: cada pedido busca o próprio envio. Ela está correta e, com um pedido só, custa o mesmo que um lote. Preveja quantos SELECTs 50 pedidos custam em cada estratégia, e se a resposta em lote pode voltar em outra ordem.

## Rode o laboratório

Use PHP 8.4+ com PDO SQLite, Composer 2, curl e tar. O executor roda resolvers reais em SQLite; não há endpoint HTTP, parser de texto GraphQL nem ORM.

```sh
(
  set -eu
  revision=2195d5a44c1ab20a6267f064b7960527187cd168
  work=$(mktemp -d)
  curl -fL "https://codeload.github.com/KaririCode-PHP/examples/tar.gz/$revision" -o "$work/examples.tar.gz"
  mkdir "$work/examples"
  tar -xzf "$work/examples.tar.gz" -C "$work/examples" --strip-components=1
  cd "$work/examples/labs/graphql-order-history"
  composer install --no-interaction --no-plugins --no-scripts
  composer test
)
```

O comando para se alguma estratégia devolver dados diferentes. Compare a saída com a [execução de amostra](https://github.com/KaririCode-PHP/examples/blob/2195d5a44c1ab20a6267f064b7960527187cd168/labs/graphql-order-history/observations-sample.jsonl):

| Pedidos | Uma consulta por pedido | DataLoader da requisição |
| ---: | ---: | ---: |
| 1 | 2 SELECTs | 2 SELECTs |
| 10 | 11 SELECTs | 2 SELECTs |
| 50 | 51 SELECTs | 2 SELECTs |

A contagem inclui a consulta inicial de pedidos, não a preparação da fixture. Com lote máximo de 3, oito envios distintos viram lotes de 3, 3 e 2: o resultado não muda e custa 4 SELECTs. Sem `shipment { tracking }` na seleção, o único SELECT é o de pedidos. O [workflow de CI](https://github.com/KaririCode-PHP/examples/blob/2195d5a44c1ab20a6267f064b7960527187cd168/.github/workflows/graphql-order-history.yml) roda o mesmo ponto de entrada.

## Onde o resolver adia

O [contexto da requisição](https://github.com/KaririCode-PHP/examples/blob/2195d5a44c1ab20a6267f064b7960527187cd168/labs/graphql-order-history/OrderHistory.php) escolhe entre as duas estratégias num único método:

```php
if ($this->loader !== null) {
    return $this->loader->load($id);
}

return $this->history->shipments([$id])[$id] ?? null;
```

`load()` enfileira a chave e devolve um valor adiado. O executor termina o nível antes de buscar as chaves enfileiradas, como descreve o [registro de decisão do KaririCode GraphQL](https://github.com/KaririCode-PHP/graphql/blob/9f94407fccb918427e87a8864dc473f5f47eb71d/docs/adr/ADR-006-deferred-values-and-batching.md). A função de lote devolve as linhas pelo ID do envio, então a ordem do SQL e os IDs ausentes não bagunçam a resposta. O [mesmo arquivo](https://github.com/KaririCode-PHP/examples/blob/2195d5a44c1ab20a6267f064b7960527187cd168/labs/graphql-order-history/OrderHistory.php) cria o loader junto com a requisição, não com o worker:

```php
$this->loader = $batch ? new DataLoader($history->shipments(...), $maxBatch) : null;
```

O KaririCode GraphQL fornece o executor e o DataLoader; a aplicação escreve o resolver e a função de lote; o SQLite guarda as linhas. O laboratório reaproveita um executor, cria um loader novo, altera um código de rastreio e confere que a requisição seguinte vê o valor novo.

## Decida quando agrupar

Todos os casos devolveram os mesmos dados na mesma ordem: 2 SELECTs para 10 e 50 pedidos em vez de 11 e 51, 4 SELECTs com lotes de 3, 3 e 2, e um SELECT quando o cliente não pediu envios. Se um campo de lista resolve um objeto relacionado para cada item, devolva um valor adiado de um loader criado para a requisição e distribua o lote pelo ID. Este laboratório não compara join, plano de consulta nem latência, e as contagens não são benchmark de vazão nem afirmação sobre banco de produção.

Se o mesmo relatório sempre precisa dos mesmos campos, um join seria mais simples que um loader? Decida o que você mediria antes de escolher; este laboratório não compara os dois.
