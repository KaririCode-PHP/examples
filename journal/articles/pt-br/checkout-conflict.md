## O identificador coincide. A requisição também?

O pedido está pago e o recibo original vale R$ 25,00. Agora o mesmo ID de pagamento chega com R$ 25,01. A identidade, sozinha, não diz se a mensagem ainda representa a mesma intenção.

## Devolver pelo identificador ou comparar a intenção?

Um desenho poderia devolver o recibo para qualquer requisição com o mesmo ID de pagamento. Parece seguro, porque o cliente sempre recebe um recibo de volta. Só que isso esconderia a mudança de valor; essa alternativa não foi medida no laboratório. A regra testada confere identidade e intenção antes de devolver o recibo. Preveja o que a mensagem com R$ 25,01 deveria mudar no banco.

## Envie o mesmo pagamento com outra intenção

| Entrada | Resposta observada | O que permanece |
| --- | --- | --- |
| Mesmo pagamento e valor, novo ID de entrega | HTTP 200 com recibo original | Estoque 3, um recibo e um registro de saída |
| Mesmo pagamento, outro valor ou moeda | HTTP 422, confirmação em conflito | O mesmo estado gravado, sem alteração |
| Pagamento original para outro pedido, ou segundo pagamento para o pedido já pago | HTTP 422, confirmação em conflito | O mesmo estado gravado, sem alteração |

Siga a [configuração local](checkout-recovery.md) e rode `composer test:journey`. Compare `different_intent` com o recibo recuperado em `lost_response` e depois confira os [15 casos observados](https://github.com/KaririCode-PHP/examples/blob/{{examples-revision}}/field-guide/labs/checkout-recovery/results/journal-journey-002/jornada.jsonl). O exemplo identifica a operação pela loja, provedor, pagamento e tipo de operação. O ID de entrega é outra coisa: identifica a mensagem.

## Onde a intenção é comparada

A [operação da aplicação](https://github.com/KaririCode-PHP/examples/blob/{{examples-revision}}/field-guide/labs/checkout-recovery/src/Checkout.php) encontra o recibo pela identidade do negócio e só o devolve quando pedido, valor e moeda coincidem:

```php
if ($issued !== null) {
    return $this->matches($issued, $confirmation)
        ? new Decision(Outcome::Replayed, $issued)
        : new Decision(Outcome::Conflict);
}
```

O [mapeamento HTTP](https://github.com/KaririCode-PHP/examples/blob/{{examples-revision}}/field-guide/labs/checkout-recovery/src/ConfirmationEndpoint.php) traduz essa decisão em status. A regra fica na aplicação; o HTTP só dá nome ao resultado:

```php
Outcome::Replayed => [200, $decision->receipt ?? []],
Outcome::Conflict => [422, ['error' => 'conflicting_confirmation']],
```

## Por que 422 e não 409

Reenviar o mesmo conteúdo nunca vai dar certo, porque a confirmação original é definitiva. O [rascunho do IETF para o header `Idempotency-Key`](https://www.ietf.org/archive/id/draft-ietf-httpapi-idempotency-key-header-08.html) usa 422 para chave reaproveitada com outro conteúdo e reserva o 409 para requisição ainda em andamento, que o cliente pode repetir mais tarde. Aqui, a identidade do pagamento faz o papel dessa chave. O rascunho ainda não é RFC, e este laboratório envia a identidade no corpo, não nesse header: a escolha alinha o vocabulário, não declara conformidade. O cliente segue uma regra só: 2xx é concluído, 409 ou 503 com `Retry-After` é tentar depois, e 422 é não reenviar este conteúdo.

## Decida o que um identificador repetido significa

Os casos observados batem com a tabela: a mesma intenção com novo ID de entrega devolveu o recibo original, e uma intenção diferente devolveu conflito sem mudar estoque, recibos ou registros de saída. Se a mesma identidade de pagamento pode chegar mais de uma vez, compare a intenção antes de devolver o recibo e rejeite uma intenção diferente sem gravar. O laboratório não autentica um provedor real nem decide como conciliar um pagamento realmente novo.

Se o provedor emitir uma correção legítima, você a trataria como repetição ou como outra operação, com histórico próprio? Decida de qual autorização e registro de auditoria precisaria antes de mudar o valor original.
