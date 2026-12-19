<?php

declare(strict_types=1);

require __DIR__ . '/vendor/autoload.php';
require __DIR__ . '/OpenApiImportMigration.php';

function verify(mixed $expected, mixed $value, string $message): void
{
    if ($expected !== $value) {
        throw new RuntimeException($message . ': ' . json_encode($value, JSON_THROW_ON_ERROR));
    }
}

/** @return array{exit:int,stdout:string} */
function runFixture(string $autoload, string $file): array
{
    $process = proc_open([PHP_BINARY, __DIR__ . '/fixtures/render.php', $autoload, $file],
        [0 => ['file', '/dev/null', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    if (!is_resource($process)) {
        throw new RuntimeException('Could not run the checked-in fixture.');
    }
    $out = stream_get_contents($pipes[1]);
    stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);

    return ['exit' => proc_close($process), 'stdout' => (string) $out];
}

$before = __DIR__ . '/fixtures/before.php';
$source = (string) file_get_contents($before);
$expected = (string) file_get_contents(__DIR__ . '/fixtures/expected.php');
$plan = OpenApiImportMigration::plan($source);
verify([], $plan['review'], 'Simple imports should need no review');
verify(2, $plan['edits'], 'Expected two targeted changes');
verify($expected, $plan['code'], 'The migration changed bytes outside the targeted names');
verify(['code' => $expected, 'edits' => 0, 'review' => []], OpenApiImportMigration::plan($expected), 'A second pass must be a no-op');
$grep = str_replace(['KaririCode\\OpenApi\\Model\\Info', 'KaririCode\\OpenApi\\Writer\\JsonWriter'],
    ['KaririCode\\OpenApi\\Core\\Model\\Info', 'KaririCode\\OpenApi\\Core\\Writer\\JsonWriter'], $source);
verify(false, $expected === $grep, 'The blind replacement control no longer changes unrelated bytes');

$ambiguous = (string) file_get_contents(__DIR__ . '/fixtures/review.php');
$held = OpenApiImportMigration::plan($ambiguous);
verify($ambiguous, $held['code'], 'An ambiguous file must remain untouched');
verify(0, $held['edits'], 'Do not partially migrate an ambiguous file');
verify(['Grouped OpenAPI import: review the whole file.', 'Dynamic constructor: review the whole file.'], $held['review'], 'Review reasons must be explicit');
$broken = '<?php use KaririCode\\OpenApi\\Model\\Info; $x = (';
verify(['code' => $broken, 'edits' => 0, 'review' => ['Parse errors: no edits planned.']], OpenApiImportMigration::plan($broken), 'A parse error must leave the source untouched');

$legacyLoader = __DIR__ . '/legacy/vendor/autoload.php';
$newLoader = __DIR__ . '/vendor/autoload.php';
$old = runFixture($legacyLoader, $before);
verify(0, $old['exit'], 'The old consumer should export against OpenAPI 1');
verify(false, runFixture($newLoader, $before)['exit'] === 0, 'The unmigrated consumer must fail on OpenAPI 2');
$temp = tempnam(sys_get_temp_dir(), 'kcode-imports-');
if ($temp === false) {
    throw new RuntimeException('Could not stage the migrated fixture.');
}
try {
    verify(strlen($plan['code']), file_put_contents($temp, $plan['code']), 'The fixture must be fully written');
    $new = runFixture($newLoader, $temp);
    verify(0, $new['exit'], 'The migrated consumer should export against OpenAPI 2');
    verify($old['stdout'], $new['stdout'], 'The OpenAPI documents must match byte for byte');
    $spec = json_decode($new['stdout'], true, flags: JSON_THROW_ON_ERROR);
    verify('Books API', $spec['info']['title'] ?? null, 'The API title must survive');
    verify('3.1.2', $spec['openapi'] ?? null, 'The OpenAPI version must survive');
    echo json_encode(['edits' => $plan['edits'], 'second_pass_edits' => 0, 'review_reasons' => $held['review'],
        'document_equal' => true, 'document_sha256' => hash('sha256', $new['stdout'])], JSON_THROW_ON_ERROR) . PHP_EOL;
} finally {
    unlink($temp);
}
