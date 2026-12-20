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
    $header = "package\tmanifest\taudit\tsbom\tspec_check\tasvs_automated\n";
    $results = [];
    $writeResults = static function () use ($dir, $header, &$results): void {
        $lines = array_map(static fn(array $row): string => implode("\t", $row), $results);
        file_put_contents($dir . '/results.tsv', $header . implode("\n", $lines) . "\n");
    };
    foreach ($catalog['scopes'] as $scope) {
        $sub = $dir . '/' . str_replace('/', '_', $scope['path']);
        mkdir($sub, 0700);
        $report = $passed;
        if ($scope['kind'] !== 'application') {
            $report['exit_code'] = 1;
            $report['checks'][0]['status'] = 'failed';
        }

        writeFixture($sub . '/spec-check.json', $report);
        $results[$scope['path']] = [$scope['path'], 0, 0, 0, $report['exit_code'], $scope['kind'] === 'application' ? 0 : 'not-an-application'];
    }
    $writeResults();

    expectExit($root, $dir, 0, 'valid declarations with an educational diagnostic failure');
    $verdict = json_decode((string) file_get_contents($dir . '/scope-admission.json'), true, flags: JSON_THROW_ON_ERROR);
    if (($verdict['application_admission'] ?? null) !== 'passed-local-checks-only'
        || ($verdict['release_certification'] ?? null) !== 'not-established'
        || array_keys($verdict['release_evidence_not_assessed'] ?? []) !== [
            'kariricode-p5-runtime', 'asvs-applicability-and-tests', 'g6-owner-security-verdict',
        ]) {
        throw new RuntimeException('Passing metadata was mislabeled as release evidence.');
    }
    echo "PASS: declarations cannot establish release certification\n";
    $app = $dir . '/01-first-app/spec-check.json';
    $setReport = static function (array $report) use ($app, &$results, $writeResults): void {
        writeFixture($app, $report);
        $results['01-first-app'][4] = $report['exit_code'];
        $writeResults();
    };

    foreach ([1 => 'failed', 2 => 'incomplete', 17 => 'incomplete'] as $exit => $expected) {
        $results['01-first-app'][5] = $exit;
        $writeResults();
        expectExit($root, $dir, 1, 'valid declarations do not hide an ASVS exit of ' . $exit, '--arfa=optional');
        $report = json_decode((string) file_get_contents($dir . '/scope-admission.json'), true, flags: JSON_THROW_ON_ERROR);
        $first = $report['scopes'][0];
        if ($first['application_declarative_gate'] !== 'passed'
            || $first['application_security_gate'] !== $expected
            || $first['command_exits']['security'] !== $exit
            || $first['blockers'] !== ['g6-automated-' . $expected]
            || $report['application_admission'] !== 'blocked') {
            throw new RuntimeException('The report did not preserve the security decision and raw exit.');
        }
    }
    $results['01-first-app'][5] = 0;
    $results['labs/address-read-after-write'][2] = 1;
    $writeResults();
    expectExit($root, $dir, 1, 'laboratory dependency audit remains mandatory');
    $results['labs/address-read-after-write'][2] = 0;

    $labPath = 'labs/address-read-after-write';
    $labFile = $dir . '/labs_address-read-after-write/spec-check.json';
    $lab = json_decode((string) file_get_contents($labFile), true, flags: JSON_THROW_ON_ERROR);
    foreach ([0, 1, 2] as $exit) {
        $incompleteLab = $lab;
        $incompleteLab['exit_code'] = $exit;
        if ($exit === 1) {
            $incompleteLab['checks'][0]['status'] = 'incomplete';
        }
        writeFixture($labFile, $incompleteLab);
        $results[$labPath][4] = $exit;
        $writeResults();
        expectExit($root, $dir, 1, 'a non-application diagnostic must be complete and consistent (exit ' . $exit . ')');
        $summary = json_decode((string) file_get_contents($dir . '/scope-admission.json'), true, flags: JSON_THROW_ON_ERROR);
        $scopes = array_column($summary['scopes'], null, 'path');
        if ($summary['critical_gate'] !== 'blocked'
            || $summary['application_admission'] !== 'passed-local-checks-only'
            || $scopes[$labPath]['blockers'] !== ['scope-spec-diagnostic-incomplete']
            || $scopes[$labPath]['official_exit'] !== $exit) {
            throw new RuntimeException('The incomplete diagnostic was not isolated to its own scope.');
        }
    }
    $duplicates = $lab;
    $duplicates['checks'][] = $duplicates['checks'][0];
    writeFixture($labFile, $duplicates);
    $results[$labPath][4] = $lab['exit_code'];
    $writeResults();
    expectExit($root, $dir, 2, 'a non-application diagnostic rejects duplicate official checks');
    writeFixture($labFile, $lab);
    $writeResults();

    $results['01-first-app'][5] = 'not-an-application';
    $writeResults();
    expectExit($root, $dir, 2, 'a generated application cannot be omitted from security');
    $results['01-first-app'][5] = 0;
    $firstResult = array_shift($results);
    $writeResults();
    expectExit($root, $dir, 2, 'missing command row fails shut');
    $results = ['01-first-app' => $firstResult, ...$results];
    $writeResults();
    file_put_contents($dir . '/results.tsv', implode("\t", $firstResult) . "\n", FILE_APPEND);
    expectExit($root, $dir, 2, 'duplicate command row fails shut');
    $results['01-first-app'][4] = 1;
    $writeResults();
    expectExit($root, $dir, 2, 'command exit disagreement with official report fails shut');
    $results['01-first-app'][4] = 0;
    $writeResults();

    $missingArfa = $passed;
    $missingArfa['exit_code'] = 1;
    $missingArfa['checks'][5]['status'] = 'failed';
    $missingArfa['checks'][5]['message'] = 'not declared; the specification requires it';
    $setReport($missingArfa);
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
    $setReport($invalidArfa);
    expectExit($root, $dir, 1, 'an invalid declared ARFA level is not waived', '--arfa=optional');

    $incomplete = $missingArfa;
    $incomplete['exit_code'] = 2;
    $setReport($incomplete);
    expectExit($root, $dir, 1, 'an incomplete official verdict is not waived', '--arfa=optional');

    $anotherFailure = $missingArfa;
    $anotherFailure['checks'][] = ['check' => 'unknown-mandatory-check', 'status' => 'failed'];
    $setReport($anotherFailure);
    expectExit($root, $dir, 1, 'another official failure is not waived', '--arfa=optional');

    $missingAsvs = $missingArfa;
    $missingAsvs['checks'][6]['status'] = 'failed';
    $setReport($missingAsvs);
    expectExit($root, $dir, 1, 'optional ARFA does not make ASVS optional', '--arfa=optional');

    $failed = $passed;
    $failed['exit_code'] = 1;
    $failed['checks'][6]['status'] = 'failed';
    $setReport($failed);
    expectExit($root, $dir, 1, 'missing ASVS declaration blocks application admission');

    $failed = $passed;
    unset($failed['checks'][2]);
    $failed['checks'] = array_values($failed['checks']);
    $setReport($failed);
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
