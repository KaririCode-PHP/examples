# Conciliação retomável: do CSV à fila de revisão

O time financeiro recebe o relatório de liquidação. Parte dos valores bate com os pedidos; outros precisam de revisão. Se o processo cair no meio do lote, a retomada não pode duplicar valores, nem tratar divergências como se tudo estivesse certo.

Este exemplo usa um **CSV fictício de uma conta em BRL**. Ele não importa o layout de nenhum provedor, não confere o extrato bancário, não lança no livro contábil e não movimenta dinheiro. Os valores são inteiros em centavos.

## Execute e inspecione

Pré-requisitos: PHP 8.4+, PDO SQLite e Composer 2. Os testes que matam processos usam Linux/POSIX.

```sh
composer install --no-interaction --no-plugins --no-scripts
php cli.php init recon.sqlite
php cli.php run recon.sqlite BATCH-01 fixtures/settlement.csv
php cli.php inspect recon.sqlite BATCH-01
php cli.php run recon.sqlite BATCH-01 fixtures/settlement.csv
composer test
```

`init` requer um caminho novo. O último `run` devolve o mesmo relatório, sem recontar valores. A primeira importação vê seis registros: **cinco entradas diferentes e uma entrega duplicada**. Dos R$ 476,50 líquidos após deduplicação, R$ 146,00 batem com os pedidos e R$ 330,50 ficam em revisão. Os três motivos são valor divergente, pedido inexistente e segundo crédito para um pedido que já teve correspondência. Os totais são de **entradas únicas atribuídas ao lote**, não do dinheiro efetivamente recebido no banco.

Para ver a deduplicação entre arquivos diferentes:

```sh
php cli.php run recon.sqlite BATCH-02 fixtures/overlap.csv
```

O segundo relatório repete `E-04`. Só `E-06` entra no total do novo lote (R$ 24,00 líquidos). Um arquivo de bytes idênticos sob outro ID de lote é recusado. Uma identidade já vista com valores diferentes interrompe o bloco com saída **3**; os blocos anteriores continuam válidos. Se o arquivo for corrigido, a política desta fixture não permite sobrescrever o lote original: não use outra etiqueta para driblar uma divergência sem resolver a causa.

## Por que a retomada funciona

- **KaririCode DataFlow 8.2.0:** `CsvSource` lê o CSV. A aplicação tira uma cópia temporária dos bytes antes de calcular o SHA-256 e passar o arquivo ao leitor. Valida as colunas e os valores antes de abrir o lote. O limite de 256 KiB e 4.096 registros é deliberado; o piloto não demonstra consumo constante de memória.
- **SQLite e regra de negócio:** o progresso e os resultados de cada bloco de dois registros entram na **mesma transação**. A chave de entrada é única dentro da conta da fixture, inclusive entre relatórios; uma marca em cada registro do lote informa se é novo ou repetido. Apenas uma correspondência integral por pedido; créditos adicionais ficam em revisão.
- **Retomada e operação:** o checkpoint é uma posição do arquivo imutável, não um contador de lançamentos. Os testes matam o processo antes e depois do commit do segundo bloco. Após a queda, o operador inspeciona o ponto durável e pode executar o mesmo comando novamente. Se um escritor não obtiver o lock no prazo, o CLI retorna **75** e pede retry; o teste de concorrência desta rodada verifica sobreposição e consistência, não o vencimento forçado desse prazo.

O checkpoint padrão do DataFlow é um arquivo com semântica de pelo menos uma vez, e não participa da transação usada aqui. Usamos o leitor da biblioteca sem trocar sua infraestrutura nem inventar uma API de lote no framework. Reflexo prático: persistir o checkpoint fora do commit deixou linhas duráveis à frente dele no controle negativo, e o teste detectou essa falha.

## Evidência e fontes

- [Contrato congelado](contract.json), [execuções](evidence/results.jsonl) e [controle negativo](evidence/negative-control.log). Foram gravados em 18/12/2026 com o DataFlow 8.1.0; em 29/12/2026, os oito casos deram o mesmo resultado com o 8.2.0.
- [Adyen: conciliação por transação](https://docs.adyen.com/reporting/settlement-reconciliation/transaction-level/) motiva a distinção entre referência do provedor, referência comercial e valores de liquidação. [Stripe: transações incluídas em um payout](https://support.stripe.com/questions/find-what-transactions-were-included-in-or-impacted-a-payout-amount) motiva o uso de um relatório detalhado. O CSV daqui não é compatível com nenhum deles.
- [Spring Batch: ItemStream](https://docs.spring.io/spring-batch/reference/readers-and-writers/item-stream.html) é uma referência de retomada por blocos. Não houve comparação de desempenho nem paridade de implementação.
- [Checkpoint do DataFlow 8.2.0](https://github.com/KaririCode-PHP/dataflow/blob/9b5534ebb065fb3d044a0d39220c975be483bc3a/src/Core/Resilience/Checkpoint.php) descreve o escopo da própria garantia. [SQLite: transações](https://www.sqlite.org/lang_transaction.html) explica a serialização usada pelo piloto.

Não testamos estornos, chargebacks, múltiplas moedas ou contas, formato real de adquirente, extrato bancário, volume de produção ou perda de máquina/disco.
