# A compra deu certo. Por que a segunda tentativa não pode cobrar de novo?

**Comércio · Idempotência, estoque e pagamento com saldo pré-pago**

Ao repetir uma compra concluída com a mesma chave e os mesmos itens, a
loja devolve o recibo original sem cobrar de novo. Se a quantidade mudar
sob a mesma chave, a operação retorna `conflict` sem gravar.

Ana compra dois livros de R$ 12,50. Se a transação for confirmada e a
resposta se perder, o valor continua sendo R$ 25,00, mesmo que cada livro
passe a custar R$ 20,00. O recibo guarda o valor pago. A identidade de Ana
e a chave da compra localizam o recibo.

## Execute em uma base descartável

Siga a [instalação](../README.md#run-the-guide) e rode
`php demo/checkout.php` em `field-guide`. Cada execução começa com cinco
livros e R$ 50,00 na carteira de Ana. As três chamadas compartilham a base.

```php
<?php

declare(strict_types=1);

use FieldGuide\Commerce\{Checkout, PriceBasket, Settle};
use FieldGuide\Flows;
use FieldGuide\Sqlite\{Database, Wallet};

require __DIR__ . '/../bootstrap.php';

$db = Database::demo();
$checkout = new Checkout(Flows::checkout(
    price: new PriceBasket(['BOOK' => 1250]),
    settle: new Settle(new Wallet($db), buyer: 'ana'),
));

$order = ['request' => 'purchase-7', 'sku' => ' book ', 'units' => 2];
foreach ([$order, $order, ['units' => 3] + $order] as $input) {
    $decision = $checkout->run($input);
    if ($decision === null) {
        echo "invalid\n";
        continue;
    }
    printf("%s %s\n", $decision->status, $decision->value ?? '-');
}
```

**Saída esperada**

```text
paid 2500
replayed 2500
conflict -
```

[Checkout](../src/Commerce/Checkout.php) devolve `null` se a entrada é
inválida, ou uma decisão da compra. `conflict` é uma decisão, não uma
entrada inválida. O demo lê o status e o valor sem acessar o estado do
pipeline.

## Confira as três decisões

| Saída | O que aconteceu | Efeito no saldo e no estoque |
| --- | --- | --- |
| `paid 2500` | A primeira tentativa gravou o recibo de R$ 25,00. | Debitou R$ 25,00 e retirou dois livros. |
| `replayed 2500` | A segunda encontrou o mesmo comprador, chave, SKU normalizado e quantidade. | Devolveu o recibo, sem nova alteração. |
| `conflict -` | A terceira tentou comprar três livros usando a mesma chave. | Manteve o recibo e não gravou. |

[Basket](../src/Commerce/Basket.php) aceita a chave, o SKU e as unidades.
A preparação normaliza `" book "` para `"BOOK"`. O comprador vem do
contexto, e o catálogo fornece o preço. Antes de alterar o estoque,
[Wallet](../src/Sqlite/Wallet.php) verifica se já existe recibo.

O comando acima usa um catálogo fixo. A [suíte](../tests/run.php) executa
a repetição com o preço unitário alterado e confere que o valor devolvido
continua sendo 2.500 centavos.

## A falha que vale a pena provocar

Abra [Wallet](../src/Sqlite/Wallet.php). A reserva só acontece se houver
estoque. Depois, o débito só acontece se houver saldo. Se o débito falhar,
a exceção atravessa a transação e provoca rollback **antes** de virar
`insufficient_funds`.

Troque `ana` por `leo` na demonstração. Leo tem R$ 1,00. Nenhuma tentativa
pode consumir estoque. A [suíte](../tests/run.php) vai além e força uma
falha na gravação do recibo, depois do débito. Ela confere as três tabelas
antes de repetir a compra.

## O que o exemplo não cobre

O exemplo guarda recibos de compras concluídas. Uma recusa por saldo
insuficiente pode virar aprovação após uma recarga. A carteira, o estoque
e os recibos usam a mesma transação SQLite. Uma adquirente externa exigiria
identidade de pagamento no provedor, reconciliação e recuperação de
respostas incertas. Um rollback local não desfaz uma cobrança remota.

[Próxima leitura · Quando o sensor pula uma leitura](telemetry.md)

## Monte a fronteira de entrada a partir de uma pasta vazia

Antes de abrir o laboratório de compras, experimente a mesma organização num aplicativo pequeno. Use PHP 8.4+, Composer e **kcli 5.4.0 ou posterior**. O projeto gerado demonstra uma inscrição, não uma compra, e não exige clonar Examples.

```sh
kcli --version
kcli new purchase-flow --install
cd purchase-flow
composer test
kcli serve
```

Em outro terminal, dentro de `purchase-flow`, execute:

```sh
curl -fsS http://127.0.0.1:8000/subscriptions \
  -H 'Content-Type: application/json' \
  --data '{"email":" Ana@Example.COM ","name":" Ana "}'
php bin/console subscribe ana@example.com Ana
```

O POST devolve HTTP 200 e `{"email":"ana@example.com","name":"Ana"}`; o comando de console termina com sucesso. Troque o e-mail do POST por `not an email` e use `curl -i` no lugar de `curl -fsS`: preveja o status e confirme que a entrada é rejeitada com HTTP 422 antes de chegar à etapa de negócio.

Abra `src/Flow/Subscribe/` e acompanhe onde cada decisão acontece:

| Arquivo | Responsabilidade |
| --- | --- |
| `SubscribeInput.php` | Descreve a entrada e como normalizar e validar seus campos. |
| `SubscribeFlow.php` | Contém a regra em `handle()`; a demonstração devolve a entrada preparada. |
| `SubscribeFlowProvider.php` | Conecta a preparação, a etapa de negócio e as duas entradas. O aplicativo o registra em `config/container.php`. |
| `SubscribeHttp.php` e `SubscribeConsole.php` | Traduzem entradas e resultados na fronteira de cada canal. |
| `tests/Flow/SubscribeFlowTest.php` | Testa a preparação e as duas formas de chamar o fluxo. |

Se a regra de compra ficar no handler HTTP, um comando do operador pode ignorá-la. Compartilhar o fluxo elimina essa divergência, mas **não** garante idempotência nem transação. O laboratório de compras mostra onde essas garantias são implementadas.

## Decida antes de repetir a compra

A alternativa mais direta é tratar cada chamada como uma nova compra. Não a implementamos como controle neste ensaio; ela não oferece a garantia exigida para repetir uma operação cujo resultado se perdeu. O caminho testado compara as mesmas informações de compra e devolve o recibo já gravado. A [suíte](../tests/run.php) prova a repetição mesmo com outro preço no catálogo, o conflito com quantidade diferente e o rollback se a gravação falhar. A animação com broker é didática.

Agora imagine que uma segunda compra intencional tem exatamente os mesmos produtos. Como o comprador indica que quer comprar de novo, em vez de repetir a primeira? Use uma nova identidade de operação; coincidência de itens não basta.
