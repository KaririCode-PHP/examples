# O forno enviou a leitura 4 antes da 3. Qual delas confirmar?

**IoT · Sequência por dispositivo, recuperação e alertas**

Quando a leitura 4 chega antes da 3, o consumidor mantém o cursor em 2.
Depois de gravar a 3, pode aceitar a 4 quando a origem reenviá-la. O cursor
representa a última leitura consecutiva gravada, não a maior que chegou.

Essa sequência vale para um único dispositivo. O exemplo associa a entrada
ao forno `oven-3` fora do payload. A demonstração não autentica sensores
nem envia confirmações de rede.

## Acompanhe o cursor

Siga a [instalação](../README.md#run-the-guide) e rode
`php demo/telemetry.php`. O protocolo usa décimos de grau Celsius.
Assim, 795 representa 79,5 °C e o limite 800 inclui exatamente 80 °C.

```php
<?php

declare(strict_types=1);

use FieldGuide\Flows;
use FieldGuide\Sqlite\{Database, SensorLog};
use FieldGuide\Telemetry\{Classify, Record, Stream};

require __DIR__ . '/../bootstrap.php';

$stream = new Stream(Flows::telemetry(
    classify: new Classify(threshold: 800),
    record: new Record(new SensorLog(Database::demo()), device: 'oven-3'),
));

function readings(): Generator
{
    foreach ([[1, 795], [2, 801], [2, 801], [4, 812], [3, 810], [4, 812]] as [$sequence, $tenthsC]) {
        yield compact('sequence', 'tenthsC');
    }
}

foreach ($stream->consume(readings()) as $result) {
    if ($result->isRejected()) {
        echo "invalid\n";
        continue;
    }
    $event = $result->run->state->data;
    printf("%s checkpoint=%d\n", $event->status, $event->value);
}
```

**Saída esperada**

```text
recorded checkpoint=1
alert checkpoint=2
duplicate checkpoint=2
gap checkpoint=2
recorded checkpoint=3
recorded checkpoint=4
```

## Confira o cursor depois de cada tentativa

| Entrada | Decisão | Motivo |
| --- | --- | --- |
| 1, 795 | recorded | A medição está abaixo do limite. |
| 2, 801 | alert | A temperatura cruzou o limite. |
| 2, 801 | duplicate | A mesma leitura já foi gravada. |
| 4, 812 | gap | Falta a leitura 3. O cursor permanece em 2. |
| 3, 810 | recorded | O consumidor grava a leitura que faltava. O forno continua quente, sem novo alerta. |
| 4, 812 | recorded | A origem reenviou a leitura 4. O forno continua quente. |

[Checkpoint](../src/Telemetry/Checkpoint.php) toma essa decisão sem abrir
uma conexão. [SensorLog](../src/Sqlite/SensorLog.php) grava o cursor e o
alerta juntos. Se a inserção do alerta falhar, a próxima tentativa ainda
encontra o cursor anterior.

Troque a temperatura da leitura 3 por 790. A última linha agora produz um
segundo alerta, ao passar de frio para quente. Sem recuperar a lacuna, o consumidor não teria observado
a transição de volta ao estado frio.

## Consumo incremental e limites

[Stream](../src/Telemetry/Stream.php) aceita um iterável e entrega um
resultado por vez. O próximo item só é solicitado quando o consumidor
avança. O fluxo carrega `FlowResult::next` e desabilita o histórico de
payloads. A [suíte](../tests/run.php) consome os primeiros 10 mil itens de uma
fonte infinita e confere a contagem. Esse teste não mede o limite de
memória do sistema nem a vazão de um broker.

O exemplo guarda a última amostra por dispositivo. Uma repetição do
cursor atual com outra temperatura é um conflito. Uma sequência mais
antiga recebe `stale`, sem comparação histórica. Em caso de lacuna, a
origem precisa reenviar os itens. Reinicialização do contador exige uma
nova época por dispositivo. O transporte, o envio dos alertas e a retenção
da tabela de alertas ficam a cargo da aplicação.

## Decida o que o cursor promete

Usar o maior número recebido é mais simples, mas pode esconder a leitura ausente. Não medimos essa alternativa. Se o cursor deve representar uma sequência consecutiva gravada, escolha o comportamento verificado: mantenha o cursor antes da lacuna, aceite a leitura faltante e só então receba a seguinte em nova entrega. A [suíte](../tests/run.php) também confere que a repetição não produz outro alerta. A entrega real pelo broker não é parte do teste.

Se o dispositivo nunca reenviar a leitura faltante, manter a lacuna aberta pode impedir progresso. Que regra o negócio aceita: esperar, sinalizar uma lacuna explícita ou descartar após um prazo? Não avance silenciosamente mantendo a promessa de completude.

[Próxima leitura · Dois clientes, o mesmo projeto 7](workspace.md)
