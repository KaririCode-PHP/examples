## O reembolso foi repetido. O suporte acha as duas tentativas?

Um operador pede o reembolso REF-17. A primeira tentativa do worker falha antes de aplicar o reembolso; a seguinte dá certo. Depois, o mesmo worker processa o REF-18. A regra: o suporte precisa achar as duas tentativas do REF-17 sob a requisição que as iniciou, o REF-18 nunca pode ficar ligado a ele, e o rastreio não pode levar o payload do provedor.

## Pai, irmã ou rastreio separado?

Fazer da tentativa que falhou a mãe da repetição parece natural: a repetição só aconteceu por causa da falha. Preveja como a árvore de rastreio deve posicionar duas entregas da mesma mensagem da fila, e o que o suporte vê quando a mensagem não leva contexto de rastreio nenhum.

## Rode os três controles

Use PHP 8.4+ com mbstring, Composer 2, curl e tar. O produtor e o worker têm estados de tracer separados; a única passagem entre eles é um envelope JSON serializado, e um coletor local confere os spans realmente emitidos. Não há driver de fila, Redis, coletor em rede nem provedor de pagamento.

```sh
(
  set -eu
  revision=47844cfc4804ecec45693d30d47caa0aa9a02c7f
  work=$(mktemp -d)
  curl -fL "https://codeload.github.com/KaririCode-PHP/examples/tar.gz/$revision" -o "$work/examples.tar.gz"
  mkdir "$work/examples"
  tar -xzf "$work/examples.tar.gz" -C "$work/examples" --strip-components=1
  cd "$work/examples/labs/refund-trace"
  composer install --no-interaction --no-plugins --no-scripts
  composer test
)
```

Compare a saída com a [execução de amostra](https://github.com/KaririCode-PHP/examples/blob/47844cfc4804ecec45693d30d47caa0aa9a02c7f/labs/refund-trace/observations-sample.jsonl):

| Controle | O que o suporte consegue ver |
| --- | --- |
| Sem contexto de rastreio na mensagem | As duas tentativas ficam em rastreios separados. O ID de negócio ainda liga os registros, mas a árvore de rastreio não consegue juntar as tentativas ao produtor. |
| W3C Trace Context na mensagem | As duas tentativas descendem do span de enfileiramento, com IDs de span diferentes e status de falha e de sucesso. O REF-18 começa a própria raiz. |
| Coletor lança erro | A aplicação ainda pede a repetição e depois conclui o REF-17 e o REF-18. Foram observadas tentativas de exportação, não entregas bem-sucedidas. |

No relógio de teste, a primeira tentativa começa 1.000 ms depois do enfileiramento e dura 40 ms; a segunda começa 3.000 ms depois e dura 25 ms. São durações sintéticas, não latência, e a idade do job na segunda tentativa inclui o histórico de agendamento das duas. O [workflow de CI](https://github.com/KaririCode-PHP/examples/blob/47844cfc4804ecec45693d30d47caa0aa9a02c7f/.github/workflows/refund-trace.yml) roda o mesmo ponto de entrada.

## Onde o contexto atravessa a fila

A única diferença entre os dois primeiros controles é uma linha em que o [produtor](https://github.com/KaririCode-PHP/examples/blob/47844cfc4804ecec45693d30d47caa0aa9a02c7f/labs/refund-trace/verify.php) monta o envelope:

```php
'headers' => $propagate ? $propagator->inject($enqueue->spanContext) : [],
```

Do outro lado, o [worker](https://github.com/KaririCode-PHP/examples/blob/47844cfc4804ecec45693d30d47caa0aa9a02c7f/labs/refund-trace/verify.php) tira o pai do envelope, e por isso cada entrega vira irmã sob o span de enfileiramento:

```php
$parent = $this->propagator->extract($job['headers']);
$span = $this->tracer->startSpan('refund.process', SpanKind::Consumer, parent: $parent);
```

O [propagador W3C Trace Context](https://github.com/KaririCode-PHP/observability/blob/fc7bfdcfa44ad9c05e09c9c3281505a347ceafd1/src/Core/Tracing/Propagator/W3CTraceContext.php) do KaririCode Observability cuida do portador. A aplicação escolhe o pai, encerra o span da tentativa no `finally` e registra o rótulo fixo `provider_unavailable` em vez do payload do provedor ou do texto da exceção. Um job que chega sem portador começa uma nova raiz.

## Decida como as tentativas aparecem

Os três controles se comportaram como o previsto. Sem contexto, nenhuma tentativa ficou ligada ao produtor; com o W3C Trace Context, as duas tentativas do REF-17 tiveram o span de enfileiramento como pai e o REF-18 começou a própria raiz; com o coletor falhando, os reembolsos terminaram mesmo assim. Se o suporte precisa acompanhar um reembolso entre repetições, leve o W3C Trace Context na mensagem, faça de cada entrega uma filha do span de enfileiramento e registre rótulos fixos de falha. Essa política de rastreio não resolve garantia de entrega, idempotência durável nem se um pagamento real já foi executado. Entre processos reais, não serialize um relógio monotônico local como se fosse um horário comparável entre máquinas.

O provedor estoura o tempo depois de já ter aplicado o reembolso. O rastreio mostra uma tentativa com falha e uma repetição com sucesso. O que garante ao suporte que o cliente não foi reembolsado duas vezes? Decida qual registro precisa responder isso, porque um rastreio não responde.
