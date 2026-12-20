## Só resta uma unidade

A loja tem uma unidade e duas requisições querem essa unidade. A regra: uma unidade só pode garantir uma reserva, e repetir a mesma requisição não pode contar como uma segunda compra. A primeira já fez `flush`, mas ainda não fez `commit`. Outra conexão já enxerga a reserva? Depois do commit, repetir essa mesma requisição equivale a fazer uma nova compra?

## Pedido novo ou a mesma tentativa?

**Faça sua previsão antes de avançar no diagrama.** Recusar toda segunda tentativa por falta de estoque parece seguro, mas também recusaria uma repetição cuja primeira resposta se perdeu. Compare uma nova chave com uma repetição idêntica. Anote quando você espera que a segunda tentativa seja recusada ou reconhecida.

## Rode os dois casos sem clonar

Use um terminal com Docker Compose v2, curl e tar. O roteiro baixa a revisão verificada, usa as dependências fixadas pelo Composer e sobe um banco isolado. A primeira execução baixa imagens; o roteiro desliga só o próprio projeto Compose ao terminar.

```sh
(
  set -eu
  revision=db0f0431a8b4d5af0d26604e52e042be1da5bda6
  work=$(mktemp -d)
  project=journal-stock-$(basename "$work" | tr '[:upper:]' '[:lower:]' | tr -cd 'a-z0-9')
  curl -fL "https://codeload.github.com/KaririCode-PHP/examples/tar.gz/$revision" -o "$work/examples.tar.gz"
  mkdir "$work/examples"
  tar -xzf "$work/examples.tar.gz" -C "$work/examples" --strip-components=1
  cd "$work/examples/labs/orm-stock-reservation"
  trap 'docker compose -p "$project" down' EXIT
  docker compose -p "$project" run --build --rm -T app php bin/verify-concurrency.php
  docker compose -p "$project" run --rm -T app php bin/verify-concurrency.php --same-key
)
```

Procure `wait_observed=1`, seguido de `second=out_of_stock` numa execução e `second=replayed` na outra. As duas terminam com `stock=0 reservations=1 outbox=1`. O [log do CI com PostgreSQL](https://github.com/KaririCode-PHP/examples/actions/runs/50542797726/job/155954201922) registra os dois resultados. É o banco que confirma o bloqueio do segundo processo; uma pausa de duração fixa não serviria de prova.

| Momento | O que o processo faz | Estado confirmado visto por outra conexão |
| --- | --- | --- |
| Antes dos pedidos | Começa com uma unidade | 1 unidade, 0 reservas, 0 registros no outbox |
| A primeira tentativa faz flush | As escritas chegam ao PostgreSQL, mas a transação continua aberta. B espera A liberar a linha. | 1 unidade, 0 reservas, 0 registros no outbox |
| A primeira tentativa faz commit | A reserva e o registro no outbox ficam visíveis. B pode ler o estado confirmado. | 0 unidades, 1 reserva, 1 registro no outbox |

Com **outra chave**, B responde **`out_of_stock`**. Com **a mesma chave e quantidade**, responde **`replayed`**. Nenhum dos dois cria outra reserva ou evento.

## Faça as verificações na ordem certa

O serviço usa uma sessão do KaririCode ORM e um bloqueio de linha do PostgreSQL. Dentro da transação ORM, `ReserveStock::reserve()` procura a chave do pedido antes de conferir o saldo, no [serviço de reserva](https://github.com/KaririCode-PHP/examples/blob/db0f0431a8b4d5af0d26604e52e042be1da5bda6/labs/orm-stock-reservation/src/ReserveStock.php):

```php
$this->connection->fetchOne('SELECT id FROM stock WHERE id = :id FOR UPDATE', ['id' => 1]);
$previous = $session->getRepository(Reservation::class)->find($requestId);
if ($previous instanceof Reservation) {
    return $previous->quantity === $quantity ? 'replayed' : 'conflict';
}
```

Um pedido novo e válido diminui o saldo e persiste uma entidade. O KaririCode ORM grava o evento no outbox na mesma transação. O [verificador](https://github.com/KaririCode-PHP/examples/blob/db0f0431a8b4d5af0d26604e52e042be1da5bda6/labs/orm-stock-reservation/bin/verify-concurrency.php) confere o estado final e os dados do evento vencedor por outra conexão.

## Decida o que a segunda requisição significa

Os dois casos terminaram com `stock=0 reservations=1 outbox=1`: a chave nova recebeu `out_of_stock`, e a repetição idêntica recebeu `replayed`. Se duas requisições podem disputar a última unidade, procure a chave do pedido antes do saldo, na mesma transação com bloqueio, e grave o registro no outbox junto com a reserva. A evidência cobre dois fluxos executados em PostgreSQL com um SKU. O diagrama representa a ordem e a visibilidade; o navegador não roda PHP. Não medimos vazão nem testamos entrega ao broker, bloqueio otimista ou outro banco.

**Mude uma condição:** mantenha a chave, mas peça duas unidades. O [verificador sequencial](https://github.com/KaririCode-PHP/examples/blob/db0f0431a8b4d5af0d26604e52e042be1da5bda6/labs/orm-stock-reservation/bin/verify.php) espera um conflito, porque a intenção mudou; os dois casos concorrentes não disputam uma quantidade alterada. Se a loja passar a vender dois SKUs, qual linha a regra de negócio deveria bloquear?
