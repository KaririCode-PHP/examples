<?php

declare(strict_types=1);

// Synthetic contract tests for the evidence reader; these are not assessment records.
$root = dirname(__DIR__);
$dir = sys_get_temp_dir() . '/examples-admission-test-' . bin2hex(random_bytes(8));
if (!mkdir($dir, 0700)) {
    throw new RuntimeException('Cannot create isolated gate fixtures.');
}

function writeFixture(string $path, array $data): void
{
    if (file_put_contents($path, json_encode($data, JSON_THROW_ON_ERROR)) === false) {
        throw new RuntimeException('Cannot write fixture.');
    }
}

function expectExit(string $root, string $dir, int $code, string $label, string ...$options): void
{
    $pipes = [];
    $process = proc_open(
        [PHP_BINARY, $root . '/tools/conformance-admission.php', $dir . '/scopes.txt', $dir, ...$options],
        [0 => ['file', '/dev/null', 'r'], 1 => ['file', $dir . '/stdout', 'w'], 2 => ['file', $dir . '/stderr', 'w']],
        $pipes,
        $root,
    );
    if (!is_resource($process) || ($actual = proc_close($process)) !== $code) {
        throw new RuntimeException($label . ' did not return ' . $code . ': ' . file_get_contents($dir . '/stderr'));
    }

    echo "PASS: $label\n";
}

try {
    $catalog = json_decode((string) file_get_contents($root . '/docs/validation/conformance-scopes.json'), true, flags: JSON_THROW_ON_ERROR);
    $paths = array_column($catalog['scopes'], 'path');
    $inventory = implode("\n", $paths) . "\n";
    file_put_contents($dir . '/scopes.txt', $inventory);
    $required = ['root_configs', 'phpstan', 'psalm', 'php-cs-fixer', 'phpunit', 'extra.kariricode.arfa.level', 'extra.kariricode.asvs.level'];
    $passed = [
        'command' => 'spec:check',
        'specification' => ['version' => '4.8.1'],
        'exit_code' => 0,
        'checks' => array_map(static fn(string $name): array => ['check' => $name, 'status' => 'passed'], $required),
    ];
    foreach ($catalog['scopes'] as $scope) {
        $sub = $dir . '/' . str_replace('/', '_', $scope['path']);
        mkdir($sub, 0700);
        $report = $passed;
        if ($scope['kind'] !== 'application') {
            $report['exit_code'] = 1;
            $report['checks'][0]['status'] = 'failed';
        }

        writeFixture($sub . '/spec-check.json', $report);
    }

    expectExit($root, $dir, 0, 'valid declarations with an educational diagnostic failure');
    $verdict = json_decode((string) file_get_contents($dir . '/scope-admission.json'), true, flags: JSON_THROW_ON_ERROR);
    if (($verdict['application_admission'] ?? null) !== 'passed-declarative-checks-only'
        || ($verdict['release_certification'] ?? null) !== 'not-established'
        || array_keys($verdict['release_evidence_not_assessed'] ?? []) !== [
            'kariricode-p5-runtime', 'asvs-applicability-and-tests', 'g6-owner-security-verdict',
        ]) {
        throw new RuntimeException('Passing metadata was mislabeled as release evidence.');
    }
    echo "PASS: declarations cannot establish release certification\n";
    $app = $dir . '/01-first-app/spec-check.json';
    $missingArfa = $passed;
    $missingArfa['exit_code'] = 1;
    $missingArfa['checks'][5]['status'] = 'failed';
    $missingArfa['checks'][5]['message'] = 'not declared; the specification requires it';
    writeFixture($app, $missingArfa);
    expectExit($root, $dir, 1, 'undeclared ARFA blocks by default');
    expectExit($root, $dir, 0, 'only the missing ARFA declaration is optional', '--arfa=optional');
    $optionalVerdict = json_decode((string) file_get_contents($dir . '/scope-admission.json'), true, flags: JSON_THROW_ON_ERROR);
    $first = array_values(array_filter($optionalVerdict['scopes'], static fn(array $row): bool => $row['path'] === '01-first-app'))[0];
    if (($optionalVerdict['arfa_requirement'] ?? null) !== 'optional'
        || ($optionalVerdict['release_certification'] ?? null) !== 'not-established'
        || $first['official_exit'] !== 1 || $first['arfa_declaration'] !== 'not-claimed') {
        throw new RuntimeException('Optional ARFA altered the official verdict or claimed verification.');
    }
    expectExit($root, $dir, 2, 'invalid ARFA mode is rejected', '--arfa=false');

    $invalidArfa = $missingArfa;
    $invalidArfa['checks'][5]['message'] = 'invalid level';
    writeFixture($app, $invalidArfa);
    expectExit($root, $dir, 1, 'an invalid declared ARFA level is not waived', '--arfa=optional');

    $incomplete = $missingArfa;
    $incomplete['exit_code'] = 2;
    writeFixture($app, $incomplete);
    expectExit($root, $dir, 1, 'an incomplete official verdict is not waived', '--arfa=optional');

    $anotherFailure = $missingArfa;
    $anotherFailure['checks'][] = ['check' => 'unknown-mandatory-check', 'status' => 'failed'];
    writeFixture($app, $anotherFailure);
    expectExit($root, $dir, 1, 'another official failure is not waived', '--arfa=optional');

    $missingAsvs = $missingArfa;
    $missingAsvs['checks'][6]['status'] = 'failed';
    writeFixture($app, $missingAsvs);
    expectExit($root, $dir, 1, 'optional ARFA does not make ASVS optional', '--arfa=optional');

    $failed = $passed;
    $failed['exit_code'] = 1;
    $failed['checks'][6]['status'] = 'failed';
    writeFixture($app, $failed);
    expectExit($root, $dir, 1, 'missing ASVS declaration blocks application admission');

    $failed = $passed;
    unset($failed['checks'][2]);
    $failed['checks'] = array_values($failed['checks']);
    writeFixture($app, $failed);
    expectExit($root, $dir, 1, 'missing required quality control blocks admission even with exit zero');

    file_put_contents($dir . '/scopes.txt', $inventory . "uncataloged-scope\n");
    expectExit($root, $dir, 2, 'uncataloged scope fails shut');

    file_put_contents($dir . '/scopes.txt', $inventory);
    unlink($app);
    expectExit($root, $dir, 2, 'no official report fails shut');
} finally {
    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST,
    );
    foreach ($iterator as $entry) {
        $entry->isDir() ? rmdir($entry->getPathname()) : unlink($entry->getPathname());
    }
    rmdir($dir);
}
