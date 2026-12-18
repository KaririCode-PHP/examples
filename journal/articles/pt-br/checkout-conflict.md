## O identificador coincide. A requisição também?

O pedido está pago e o recibo original vale R$ 25,00. Agora o mesmo ID de pagamento chega com R$ 25,01. A identidade, sozinha, não diz se a mensagem ainda representa a mesma intenção.

## Compare a identidade e a intenção separadamente

Um desenho poderia devolver o recibo para qualquer requisição com o mesmo ID de pagamento. Isso esconderia a mudança de valor; essa alternativa não foi medida no laboratório. A regra testada confere identidade e intenção antes de devolver o recibo.

| Entrada | Resposta observada | O que permanece |
| --- | --- | --- |
| Mesmo pagamento e valor, novo ID de entrega | HTTP 200 com recibo original | Estoque 3, um recibo e um registro de saída |
| Mesmo pagamento, outro valor ou moeda | HTTP 422, confirmação em conflito | O mesmo estado gravado, sem alteração |
| Pagamento original para outro pedido, ou segundo pagamento para o pedido já pago | HTTP 422, confirmação em conflito | O mesmo estado gravado, sem alteração |

Veja a [decisão em PHP](https://github.com/KaririCode-PHP/examples/blob/{{examples-revision}}/field-guide/labs/checkout-recovery/src/Checkout.php), o [mapeamento HTTP](https://github.com/KaririCode-PHP/examples/blob/{{examples-revision}}/field-guide/labs/checkout-recovery/src/ConfirmationEndpoint.php) e os [15 casos observados](https://github.com/KaririCode-PHP/examples/blob/{{examples-revision}}/field-guide/labs/checkout-recovery/results/journal-journey-002/jornada.jsonl). O exemplo identifica a operação pela loja, provedor, pagamento e tipo de operação. O ID de entrega é outra coisa: identifica a mensagem.

## Por que 422 e não 409

Reenviar o mesmo conteúdo nunca vai dar certo, porque a confirmação original é definitiva. O rascunho do IETF para o header `Idempotency-Key` usa 422 para chave reaproveitada com outro conteúdo e reserva o 409 para requisição ainda em andamento, que o cliente pode repetir mais tarde. Aqui, a identidade do pagamento faz o papel dessa chave. O cliente segue uma regra só: 2xx é concluído, 409 ou 503 com `Retry-After` é tentar depois, e 422 é não reenviar este conteúdo.

## Rode e mude a pergunta

Siga a [configuração local](checkout-recovery.md) e rode `composer test:journey`. Compare `different_intent` com o recibo recuperado em `lost_response`. O laboratório não autentica um provedor real nem decide como conciliar um pagamento realmente novo.

Se o provedor emitir uma correção legítima, você a trataria como repetição ou como outra operação, com histórico próprio? Decida de qual autorização e registro de auditoria precisaria antes de mudar o valor original.
