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
