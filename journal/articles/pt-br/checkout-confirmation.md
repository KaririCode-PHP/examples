## O cliente precisa de um recibo, não só de uma confirmação

O provedor já confirmou um pagamento fictício de R$ 25,00. O pedido está pendente e o estoque tem cinco unidades. Você precisa gravar o pedido, retirar as duas unidades e devolver um recibo que corresponda ao que ficou no banco.

## Enviar o recibo antes ou depois do commit?

Responder antes do commit pode dizer ao cliente que existe um pedido quando o banco não guardou nenhum recibo. Isso é um risco de projeto, não uma implementação de resposta antecipada medida aqui. O desenho testado responde após o commit. Compare a execução normal com a interrupção imediatamente antes da gravação definitiva.

| Execução | O que o cliente vê | O que fica gravado |
| --- | --- | --- |
| Confirmação normal | HTTP 201 com recibo | Pedido pago, estoque 3, um recibo e um registro de saída |
| Queda antes do commit | Nenhum byte HTTP | Pedido pendente, estoque 5, sem recibo nem registro de saída |
| Nova tentativa após a queda | HTTP 201, primeira aceitação | O pedido é gravado uma vez |

[Veja a operação em PHP](https://github.com/KaririCode-PHP/examples/blob/{{examples-revision}}/field-guide/labs/checkout-recovery/src/Checkout.php) e os [resultados observados](https://github.com/KaririCode-PHP/examples/blob/{{examples-revision}}/field-guide/labs/checkout-recovery/results/journal-journey-002/jornada.jsonl). O KaririCode monta e encaminha a requisição; o SQLite fornece a transação usada no exemplo.

## Rode e mude uma condição

Use a [configuração local](checkout-recovery.md) e rode `composer test:journey` no diretório do laboratório. Compare as linhas `normal` e `before_commit`. Não há cobrança real nem entrega de mensagem a um broker.

Se o processo cair **depois** de gravar, a nova tentativa vai criar o pedido outra vez? Faça sua previsão e [continue para a resposta perdida](checkout-recovery.md).
