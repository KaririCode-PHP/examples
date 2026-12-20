## Antes de apertar Enter: o pagamento já aconteceu

O provedor confirma o pagamento de um pedido. Sua aplicação grava a confirmação, mas o processo cai **antes de responder**. Chega outra entrega da mesma confirmação. Ela precisa devolver o recibo já gravado, sem baixar o estoque novamente.

Este laboratório aplica uma confirmação **fictícia, já emitida**. Não cobra dinheiro. O registro de saída (`outbox`) fica no SQLite; não é publicado para um broker.

## Três respostas para o mesmo segundo pedido

Escolha uma estratégia no diagrama e avance até a última etapa. Antes de trocar, explique o que ficou no banco e o que a pessoa do outro lado recebeu. As três opções partem do mesmo pagamento gravado e da mesma resposta perdida.

| Estratégia | Quem recupera o recibo? | Estoque, recibos e registros de saída |
| --- | --- | --- |
| A · Rejeitar a repetição | Ninguém no fluxo testado. O cliente recebe HTTP 409. | 3 unidades, 1 recibo, 1 registro |
| B · Devolver o original | O cliente recebe HTTP 200 e o mesmo recibo, pelo próprio POST. | 3 unidades, 1 recibo, 1 registro |
| C · Consultar pelo CLI | O cliente recebe HTTP 409. Um operador recupera o recibo pelo terminal. | 3 unidades, 1 recibo, 1 registro |

[Veja os 15 resultados brutos](https://github.com/KaririCode-PHP/examples/blob/{{examples-revision}}/field-guide/labs/checkout-recovery/results/journal-journey-002/jornada.jsonl). Antes de trocar de estratégia, preveja qual delas deixa o cliente concluir sem ajuda.

## Execute e veja o recibo voltar

Você precisa de Git, PHP 8.4+, PDO SQLite, Composer 2 e um terminal Linux para executar os testes que encerram processos. Confirme a extensão com `php --ri pdo_sqlite`. O servidor é apenas local.

```sh
git clone https://github.com/KaririCode-PHP/examples.git kariricode-examples
cd kariricode-examples
git checkout --detach {{examples-revision}}
cd field-guide/labs/checkout-recovery
composer install --no-interaction --no-plugins --no-scripts
php demo.php init checkout.sqlite
php -S 127.0.0.1:8080 index.php
```

Em outro terminal, na mesma pasta:

```sh
confirm() {
  curl -i -w '\n' http://127.0.0.1:8080/confirmations \
    -H 'Content-Type: application/json' \
    --data "{\"event_id\":\"$1\",\"payment_id\":\"payment-01\",\"order_id\":\"ORDER-01\",\"amount_cents\":$2,\"currency\":\"BRL\"}"
}
confirm delivery-01 2500
confirm delivery-02 2500
confirm delivery-03 2501
php demo.php receipt checkout.sqlite ORDER-01
```

A primeira entrega devolve **201**; a segunda, **200 com o mesmo recibo**. Só mudou o ID de entrega, não o pagamento. A terceira devolve **422**: tenta aplicar a mesma operação com outro valor, e reenviá-la igual nunca daria certo. A consulta do operador confirma o recibo original de R$ 25,00. O estoque vai de 5 para 3 uma única vez. Para repetir a partir do zero, use outro arquivo de banco; o comando de inicialização não sobrescreve o existente.

## Veja o que acontece se o processo cair

```sh
composer test
composer test:journey
php tests/busy.php kariri
```

A suíte usa um banco descartável e processos próprios. **No caso P02**, ela mantém o processo numa barreira depois do commit, encerra-o e verifica que a conexão não recebeu nenhum byte HTTP. Outro processo recebe a tentativa seguinte, responde 200 e devolve o recibo original. **No P06**, inverte a falha: o processo cai antes do commit. Pedido e estoque continuam como antes; a nova tentativa é a primeira confirmação válida. O teste adicional força espera real pelo bloqueio do SQLite: devolve **503** com `Retry-After: 1` e, após a liberação, o novo pedido HTTP devolve o mesmo recibo.

## Onde a regra mora

O KaririCode inicializa a aplicação, resolve o handler e roteia o HTTP. [O caso de uso](https://github.com/KaririCode-PHP/examples/blob/{{examples-revision}}/field-guide/labs/checkout-recovery/src/Checkout.php) decide com base no pagamento estável, não no identificador da entrega. A loja, o provedor e o tipo de operação vêm da fixture no servidor; o dinheiro é representado em centavos. Pedido, estoque, recibo e outbox entram na mesma transação. O HTTP só confirma depois do commit.

O [adaptador de teste em PHP](https://github.com/KaririCode-PHP/examples/blob/{{examples-revision}}/field-guide/labs/checkout-recovery/tests/JourneyHttp.php) guarda o único código que muda entre as estratégias. A e C transformam o 200 da repetição em 409 `already_confirmed`; B devolve o recibo original:

```php
return $status === 200 && $this->variant !== 'B'
    ? [409, ['error' => 'already_confirmed']]
    : [$status, $body];
```

O código de aplicação e a transação são os mesmos nas três alternativas.

Em produção, ainda faltam autenticar o provedor, verificar o vínculo entre pagamento e loja, tratar a publicação da outbox e homologar no ambiente real. A consulta deste laboratório tem uma guarda contra escrita na conexão SQLite, não isolamento de arquivo ou uma política de acesso do operador.

[Veja a animação do checkout](checkout.md) para visualizar a perda da resposta. A animação ilustra a ideia; quem comprova este caso são os testes. [Abra o protocolo e os dados da comparação](https://github.com/KaririCode-PHP/examples/tree/{{examples-revision}}/field-guide/labs/checkout-recovery/results): KaririCode, Laravel e Symfony recuperaram o recibo com a mesma lógica de negócio.

## Decida quem recupera o recibo

As três estratégias terminaram com o mesmo estado gravado: três unidades, um recibo e um registro de saída. Só mudou o caminho do cliente até o recibo. Se o requisito é **o cliente recuperar o recibo sem ajuda**, escolha B. C pode servir como contingência para o operador que tem acesso local ao banco, não como substituto ao POST. A e C não são algoritmos diferentes de gravação: rejeitam do mesmo jeito no HTTP; o caminho do operador é que muda. Nenhum dos resultados mede latência, e o ensaio sequencial local **não mede capacidade de produção**.

**Mude uma condição:** chegou uma segunda entrega com outro valor e a mesma identidade de pagamento. Você ainda devolveria o recibo? Faça sua previsão e [confira o conflito](checkout-conflict.md).
