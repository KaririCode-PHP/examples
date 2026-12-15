# O forno enviou a leitura 4 antes da 3. Qual delas confirmar?

**IoT · Sequência por dispositivo, recuperação e alertas**

O sensor de um forno envia uma amostra a cada intervalo. Um pacote se
repete, outro chega atrasado. Se o consumidor confirmar o maior número que
viu, poderá perder justamente a leitura em que o forno esfriou e voltou a
aquecer.

Aqui o consumidor só avança até a última leitura consecutiva gravada. O
identificador do forno vem da conexão confiável. O número de sequência
vale apenas dentro daquele dispositivo.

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

## A quarta linha explica a escolha

| Entrada | Decisão | Motivo |
| --- | --- | --- |
| 1, 795 | recorded | A medição está abaixo do limite. |
| 2, 801 | alert | A temperatura cruzou o limite. |
| 2, 801 | duplicate | A mesma leitura já foi gravada. |
| 4, 812 | gap | Falta a leitura 3. O cursor permanece em 2. |
| 3, 810 | recorded | A sequência voltou a ser contínua. |
| 4, 812 | recorded | A origem reenviou a leitura 4. O forno continua quente. |

[Checkpoint](../src/Telemetry/Checkpoint.php) toma essa decisão sem abrir
uma conexão. [SensorLog](../src/Sqlite/SensorLog.php) grava o cursor e o
alerta juntos. Se a inserção do alerta falhar, a próxima tentativa ainda
encontra o cursor anterior.

Troque a temperatura da leitura 3 por 790. A última linha agora produz um
segundo alerta. Sem recuperar a lacuna, o consumidor não teria observado
a transição de volta ao estado frio.

## Consumo contínuo com memória limitada

[Stream](../src/Telemetry/Stream.php) aceita um iterável e entrega um
resultado por vez. O próximo item só é solicitado quando o consumidor
avança. O fluxo carrega `FlowResult::next` e desabilita o histórico de
payloads. A [suíte](../tests/run.php) conecta uma fonte infinita a um
segundo adaptador, interrompe após 10 mil itens e confere a contagem.

O exemplo guarda a última amostra por dispositivo. Uma repetição do
cursor atual com outra temperatura é um conflito. Uma sequência mais
antiga recebe `stale`, sem comparação histórica. Em caso de lacuna, a
origem precisa reenviar os itens. Reinicialização do contador exige uma
nova época por dispositivo. O transporte, o envio dos alertas e a retenção
da tabela de alertas ficam a cargo da aplicação.

[Próxima leitura · Dois clientes, o mesmo projeto 7](workspace.md)
