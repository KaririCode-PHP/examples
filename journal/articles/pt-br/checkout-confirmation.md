## O cliente precisa de um recibo, não só de uma confirmação

O provedor já confirmou um pagamento fictício de R$ 25,00. O pedido está pendente e o estoque tem cinco unidades. Você precisa gravar o pedido, retirar as duas unidades do estoque e devolver um recibo que corresponda ao que ficou no banco.

## Enviar o recibo antes ou depois do commit?

Responder primeiro é tentador: o cliente espera menos. Só que uma resposta enviada antes do commit pode dizer ao cliente que existe um pedido quando o banco não guardou nenhum recibo. Isso é um risco de projeto, não uma implementação de resposta antecipada medida aqui. O desenho testado responde após o commit. Antes de rodar, preveja o que fica gravado se o processo parar logo antes do commit.

## Pare o processo antes do commit

| Execução | O que o cliente vê | O que fica gravado |
| --- | --- | --- |
| Confirmação normal | HTTP 201 com recibo | Pedido pago, estoque 3, um recibo e um registro de saída |
| Queda antes do commit | Nenhum byte HTTP | Pedido pendente, estoque 5, sem recibo nem registro de saída |
| Nova tentativa após a queda | HTTP 201, primeira aceitação | O pedido é gravado uma vez |

Use a [configuração local](checkout-recovery.md) e rode `composer test:journey` no diretório do laboratório. Compare as linhas `normal` e `before_commit` nos [resultados observados](https://github.com/KaririCode-PHP/examples/blob/{{examples-revision}}/field-guide/labs/checkout-recovery/results/journal-journey-002/jornada.jsonl). Não há cobrança real nem entrega de mensagem a um broker.

## Onde o recibo espera o commit

A [operação da aplicação](https://github.com/KaririCode-PHP/examples/blob/{{examples-revision}}/field-guide/labs/checkout-recovery/src/Checkout.php) decide dentro da transação e faz o commit antes de retornar:

```php
try {
    $decision = $this->decide($confirmation);
    if ($decision->outcome === Outcome::Accepted) {
        $this->signal('before_commit');
    }
    $this->db->exec('COMMIT');
} catch (Throwable $error) {
    $this->db->exec('ROLLBACK');
    throw $error;
}
```

`signal('before_commit')` é o ponto em que o teste derruba o processo. Se algo falhar antes do `COMMIT`, o rollback mantém o pedido pendente e o estoque em cinco. A camada HTTP só recebe a decisão depois que esse método retorna. O KaririCode roteia a requisição e monta o handler; o SQLite fornece a transação usada no exemplo.

## Decida quando enviar o recibo

Os dois casos se comportaram como o previsto: a confirmação normal devolveu um recibo com uma única baixa de estoque, e a queda antes do commit não deixou recibo nem registro de saída e manteve o estoque, então a nova tentativa virou a primeira aceitação. Se o recibo precisa corresponder ao que ficou gravado, envie-o só depois do commit. Este laboratório não implementou nem mediu resposta antecipada, latência ou captura real de pagamento.

Se o processo cair **depois** de gravar, a nova tentativa vai criar o pedido outra vez? Faça sua previsão e [continue para a resposta perdida](checkout-recovery.md).
