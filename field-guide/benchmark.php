<?php

declare(strict_types=1);

use FieldGuide\Arfa\{Decision, Prepare};
use FieldGuide\Flows;
use FieldGuide\Telemetry\{Classify, Journal, Reading, Record, Sample};
use KaririCode\Framework\Core\Flow\Flow;
use KaririCode\Framework\Core\Pipeline\{Stage, StatePipeline};
use KaririCode\Framework\Core\State\RetentionPolicy;

require __DIR__ . '/bootstrap.php';

final class Probe implements Journal
{
    public function append(string $device, Sample $sample): Decision
    {
        return new Decision($sample->hot ? 'hot' : 'cold', $sample->reading->sequence);
    }

    public static function decode(mixed $wire): ?Reading
    {
        if (!is_array($wire) || count($wire) !== 2
            || !is_int($wire['sequence'] ?? null) || !is_int($wire['tenthsC'] ?? null)) {
            return null;
        }
        return new Reading($wire['sequence'], $wire['tenthsC']);
    }
}

function manual(Classify $classify, Record $record): Flow
{
    return new Flow(
        preparation: (new Prepare(Probe::decode(...)))->phases(),
        pipeline: new StatePipeline([
            Stage::data('classify', $classify->handle(...)),
            Stage::data('record', $record->handle(...)),
        ]),
        retention: RetentionPolicy::disabled(),
    );
}

function measure(Flow $flow): array
{
    $times = [];
    for ($i = -500; $i < 5000; ++$i) {
        $valid = $i % 5 !== 0;
        $wire = ['sequence'=>$i + 501, 'tenthsC'=>$valid ? 800 : 1501];
        $start = hrtime(true);
        $result = $flow->run($wire);
        $elapsed = hrtime(true) - $start;
        if ($valid ? ($result->run?->state->data->status !== 'hot'
            || $result->run->state->data->value !== $i + 501) : !$result->isRejected()) {
            throw new RuntimeException('Invalid measurement');
        }
        if ($i >= 0) {
            $times[] = $elapsed;
        }
    }
    sort($times);
    return [array_sum($times) / count($times), $times[4749], $times[4949]];
}

$classify = new Classify(800);
$record = new Record(new Probe(), 'probe');
$cases = ['manual'=>manual($classify, $record), 'generated'=>Flows::telemetry($classify, $record)];
echo "round,profile,mean_ns,p95_ns,p99_ns\n";
for ($round = 1; $round <= 12; ++$round) {
    foreach ($cases as $name => $flow) {
        echo implode(',', [$round, $name, ...measure($flow)]) . "\n";
    }
    $cases = array_reverse($cases, true);
}
