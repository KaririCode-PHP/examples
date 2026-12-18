## Antes de apertar Enter: o pagamento já aconteceu

O provedor confirma o pagamento de um pedido. Sua aplicação grava a confirmação, mas o processo cai **antes de responder**. Chega outra entrega da mesma confirmação. Ela precisa devolver o recibo já gravado, sem baixar o estoque novamente.

Este laboratório aplica uma confirmação **fictícia, já emitida**. Não cobra dinheiro. O registro de saída (`outbox`) fica no SQLite; não é publicado para um broker.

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

A primeira entrega devolve **201**; a segunda, **200 com o mesmo recibo**. Só mudou o ID de entrega, não o pagamento. A terceira devolve **409**: tenta aplicar a mesma operação com outro valor. A consulta do operador confirma o recibo original de R$ 25,00. O estoque vai de 5 para 3 uma única vez. Para repetir a partir do zero, use outro arquivo de banco; o comando de inicialização não sobrescreve o existente.

## Veja o que acontece se o processo cair

```sh
composer test
php tests/busy.php kariri
```

A suíte usa um banco descartável e processos próprios. **No caso P02**, ela mantém o processo numa barreira depois do commit, encerra-o e verifica que a conexão não recebeu nenhum byte HTTP. Outro processo recebe a tentativa seguinte, responde 200 e devolve o recibo original. **No P06**, inverte a falha: o processo cai antes do commit. Pedido e estoque continuam como antes; a nova tentativa é a primeira confirmação válida. O teste adicional força espera real pelo bloqueio do SQLite: devolve **503** com `Retry-After: 1` e, após a liberação, o novo pedido HTTP devolve o mesmo recibo.

## Onde a regra mora

O KaririCode inicializa a aplicação, resolve o handler e roteia o HTTP. [O caso de uso](https://github.com/KaririCode-PHP/examples/blob/{{examples-revision}}/field-guide/labs/checkout-recovery/src/Checkout.php) decide com base no pagamento estável, não no identificador da entrega. A loja, o provedor e o tipo de operação vêm da fixture no servidor; o dinheiro é representado em centavos. Pedido, estoque, recibo e outbox entram na mesma transação. O HTTP só confirma depois do commit.

Em produção, ainda faltam autenticar o provedor, verificar o vínculo entre pagamento e loja, tratar a publicação da outbox e homologar no ambiente real. A consulta deste laboratório tem uma guarda contra escrita na conexão SQLite, não isolamento de arquivo ou uma política de acesso do operador.

[Veja a animação do checkout](checkout.md) para visualizar a perda da resposta. A animação ilustra a ideia; quem comprova este caso são os testes. [Abra o protocolo e os dados da comparação](https://github.com/KaririCode-PHP/examples/tree/{{examples-revision}}/field-guide/labs/checkout-recovery/results): KaririCode, Laravel e Symfony recuperaram o recibo com a mesma lógica de negócio. O ensaio sequencial local **não mede capacidade de produção**.
