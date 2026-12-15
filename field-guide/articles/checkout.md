# A compra deu certo. Por que a segunda tentativa não pode cobrar de novo?

**Comércio · Idempotência, estoque e pagamento com saldo pré-pago**

Ana compra dois livros de R$ 12,50. O saldo é debitado e o banco confirma a
transação. A resposta se perde. Quando o aplicativo envia o pedido de novo,
qual valor a loja deve devolver se o livro agora custa R$ 20,00?

Neste exemplo, R$ 25,00. O preço da primeira compra está no recibo. Para
encontrá-lo, a loja usa a identidade de Ana e a chave da tentativa, mesmo
que o catálogo tenha mudado.

## Execute em uma base descartável

Siga a [instalação](../README.md#run-the-guide) e rode
`php demo/checkout.php` em `field-guide`. Cada execução começa com cinco
livros e R$ 50,00 na carteira de Ana. As três chamadas compartilham a base.

```php
<?php

declare(strict_types=1);

use FieldGuide\Commerce\{PriceBasket, Settle};
use FieldGuide\Flows;
use FieldGuide\Sqlite\{Database, Wallet};

require __DIR__ . '/../bootstrap.php';

$db = Database::demo();
$checkout = Flows::checkout(
    price: new PriceBasket(['BOOK' => 1250]),
    settle: new Settle(new Wallet($db), buyer: 'ana'),
);

$order = ['request' => 'purchase-7', 'sku' => ' book ', 'units' => 2];
foreach ([$order, $order, ['units' => 3] + $order] as $input) {
    $result = $checkout->run($input);
    if ($result->isRejected()) {
        echo "invalid\n";
        continue;
    }
    $receipt = $result->run->state->data;
    printf("%s %s\n", $receipt->status, $receipt->value ?? '-');
}
```

**Saída esperada**

```text
paid 2500
replayed 2500
conflict -
```

## Leia a operação de trás para frente

Na terceira linha, a quantidade passou de dois para três com a mesma
chave. Retornar o recibo antigo esconderia a alteração. Criar outro débito
permitiria cobrar duas vezes. A decisão `conflict` exige que o cliente
resolva a divergência.

Na segunda linha, comprador, chave, SKU e quantidade coincidem. A leitura
do recibo precede qualquer alteração em estoque ou saldo. O preço calculado
para esta tentativa pode até ser diferente. A resposta usa os centavos do
recibo original.

Na primeira linha, [Basket](../src/Commerce/Basket.php) aceita apenas
chave, SKU e unidades. O SKU recebe `trim` e `upper_case` antes da validação.
Por isso `" book "` e `"BOOK"` identificam o mesmo produto. O comprador
vem do contexto confiável. O preço em centavos vem do catálogo da loja.

## A falha que vale a pena provocar

Abra [Wallet](../src/Sqlite/Wallet.php). A reserva só acontece se houver
estoque. Depois, o débito só acontece se houver saldo. Se o débito falhar,
a exceção atravessa a transação e provoca rollback **antes** de virar
`insufficient_funds`.

Troque `ana` por `leo` na demonstração. Leo tem R$ 1,00. Nenhuma tentativa
pode consumir estoque. A [suíte](../tests/run.php) vai além e força uma
falha na gravação do recibo, depois do débito. Ela confere as três tabelas
antes de repetir a compra.

## Onde termina a garantia

O exemplo guarda recibos de compras concluídas. Uma recusa por saldo
insuficiente pode virar aprovação após uma recarga. A carteira, o estoque
e os recibos usam a mesma conexão SQLite. Uma adquirente externa exigiria
identidade de pagamento no provedor, reconciliação e recuperação de
respostas incertas. Um rollback local não desfaz uma cobrança remota.

[Próxima leitura · Quando o sensor pula uma leitura](telemetry.md)
