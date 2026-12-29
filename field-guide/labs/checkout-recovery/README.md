# Checkout: recupere o recibo sem baixar o estoque duas vezes

Um provedor já confirmou o pagamento de um pedido. Seu serviço grava a confirmação, mas cai antes de responder. Na tentativa seguinte, o cliente precisa receber o recibo original, sem uma nova baixa de estoque nem um segundo evento.

Este piloto usa **KaririCode Framework 6.6.1**, PHP 8.4+, Composer e SQLite com PDO. A suíte de falhas roda em Linux e usa processos PHP e sockets TCP locais. Os dados são fictícios: o exemplo não cobra, não autentica um provedor e não envia mensagens a um broker. **Não exponha o servidor de demonstração.**

## Rode em três passos

```sh
composer install
composer test
```

Para acompanhar uma confirmação manualmente, use um arquivo novo:

```sh
php demo.php init checkout.sqlite
php -S 127.0.0.1:8080 index.php
```

Em outro terminal:

```sh
curl -i http://127.0.0.1:8080/confirmations \
  -H 'Content-Type: application/json' \
  -d '{"event_id":"delivery-01","payment_id":"payment-01","order_id":"ORDER-01","amount_cents":2500,"currency":"BRL"}'
php demo.php receipt checkout.sqlite ORDER-01
```

A primeira chamada retorna **201**. Troque só `event_id` e repita: **200** com o mesmo recibo. Mantenha `payment_id` e mude `amount_cents`: **422**, porque reenviar o mesmo conteúdo nunca vai dar certo (decisão D-01 da KC-JRN-SPEC-001). A consulta do operador não altera os dados. Na fixture, o pedido começa pendente com duas unidades reserváveis e estoque total de cinco; ao final, fica pago e há três unidades em estoque.

## Por que funciona

1. O framework recebe e roteia o HTTP. O código de aplicação distingue a **entrega** (`event_id`) do **pagamento** (`payment_id`). Loja, provedor e tipo de operação são definidos no servidor da fixture.
2. O caso de uso busca um recibo para a operação antes de tentar alterar o pedido. Mesmo pagamento e mesma intenção devolvem o recibo persistido. Alterar pedido, valor ou moeda sob a mesma identidade dá conflito. Outro pagamento não libera o mesmo pedido.
3. O SQLite serializa as escritas com `BEGIN IMMEDIATE`. Pedido, estoque, recibo e registro de saída (`outbox`) ficam na mesma transação. A resposta só é produzida depois do commit. Se a aquisição do bloqueio de escrita expirar, a API informa **503** e pede nova tentativa.
4. O operador pode consultar o recibo pelo pedido num processo separado. O registro na outbox é uma intenção de publicação, não evidência de que a publicação aconteceu.

O mecanismo de consistência está em `src/Checkout.php` e no esquema SQLite, não no núcleo do framework. `src/Http.php` adapta as decisões ao HTTP. `tests/router.php` injeta barreiras somente nos processos de teste; não há comando de falha no endpoint.

## Leia a evidência

`contract.json` é o contrato congelado na Rodada 3, preservado byte a byte. `contract-v2.json` é o mesmo contrato com o conflito em 422 (D-01) e é o que `composer test` executa. O campo `status` dos dois descreve a pré-inscrição, não o resultado. As execuções verificadas ficam em `results/`; foram gravadas em 18/12/2026, com o KaririCode Framework 6.1.0. Em 29/12/2026, o contrato, a jornada e o ensaio de bloqueio deram os mesmos resultados com a versão 6.6.1. A prova cobre falha de processo no laboratório, não desligamento da máquina, perda de disco, alta carga ou processamento distribuído. Para produção, ainda é preciso autenticar o provedor, validar o vínculo do pagamento com a loja, observar e tratar a entrega da outbox e homologar no ambiente real.

### Execute o mesmo contrato em Laravel e Symfony

Os adaptadores são controles funcionais, não amostras de código idiomático para uma comparação de ergonomia. Eles usam o mesmo simulador de confirmação, o mesmo caso de uso e o mesmo banco; a diferença é a entrada HTTP real por cada framework. Como compartilham `src/ConfirmationEndpoint.php`, também respondem 422 ao conflito. Os arquivos `results/laravel-contract.jsonl` e `results/symfony-contract.jsonl` são da Rodada 5, anterior à D-01, e registram o 409.

```sh
composer --working-dir=adapters/laravel install
composer --working-dir=adapters/symfony install
php tests/run.php laravel
php tests/run.php symfony
```

## Run the observed lock timeout

With KaririCode dependencies installed, run `php tests/busy.php kariri`. One worker holds a write transaction while another waits and returns HTTP 503 with `Retry-After: 1`. Release the first worker, then retry to retrieve the original receipt with HTTP 200. This test uses its own temporary database; it does not affect a running demonstration.

[Round 5 report (Portuguese)](results/REPORT.pt-BR.md) and [raw evidence](results/) are the measurements of the same application code before the Journal integration, with KaririCode Framework 6.1.0. For publication, the KaririCode manifest added the required PDO SQLite extension. The manifest and the lock have moved to newer releases since then, and the times were not measured again.

## Compare como recuperar o recibo

`composer test:journey` compara três políticas com a mesma confirmação, o mesmo
banco e cinco cenários. Rejeitar uma repetição preserva a gravação, mas não
recupera o recibo para o cliente. O mesmo POST pode devolver o recibo original,
ou o operador local pode consultá-lo via CLI. O segundo caminho não equivale a
recuperação HTTP automática. A variação da resposta fica no router de teste.

Veja o [protocolo congelado](protocolo-002.json) e os
[resultados reproduzíveis](results/journal-journey-002/README.pt-BR.md). A
coleta anterior, com o conflito em 409, continua em
[KC-JRN-EXP-001](results/journal-journey/README.pt-BR.md).
Isso testa comportamento funcional, não desempenho nem prontidão de produção.
