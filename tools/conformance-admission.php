<?php

declare(strict_types=1);

// Admission for the Examples workspace only. Never changes DevKit's official verdict.
const CONFIGURATION_CHECKS = ['root_configs', 'phpstan', 'psalm', 'php-cs-fixer', 'phpunit'];
const DECLARATION_CHECKS = ['extra.kariricode.arfa.level', 'extra.kariricode.asvs.level'];
const SCOPE_KINDS = ['application', 'lab', 'legacy-fixture', 'comparator'];

/** @return array<string, mixed> */
function readObject(string $path): array
{
    $contents = file_get_contents($path);
    if ($contents === false) {
        throw new RuntimeException('Cannot read evidence: ' . $path);
    }

    $result = json_decode($contents, true, flags: JSON_THROW_ON_ERROR);
    if (!is_array($result) || array_is_list($result)) {
        throw new RuntimeException('Expected a JSON object: ' . $path);
    }

    return $result;
}

/** @return array<string, array<string, mixed>> */
function readScopes(string $root, string $tracked): array
{
    $catalog = readObject($root . '/docs/validation/conformance-scopes.json');
    if ($catalog['schema_version'] !== 1 || !is_array($catalog['scopes']) || !array_is_list($catalog['scopes'])) {
        throw new RuntimeException('Invalid conformance catalog schema.');
    }

    $scopes = [];
    foreach ($catalog['scopes'] as $scope) {
        if (
            !is_array($scope)
            || !is_string($scope['path'] ?? null)
            || preg_match('~\A[a-z0-9-]+(?:/[a-z0-9-]+)*\z~', $scope['path']) !== 1
            || isset($scopes[$scope['path']])
            || !in_array($scope['kind'] ?? null, SCOPE_KINDS, true)
            || !is_string($scope['behavior_workflow'] ?? null)
            || preg_match('~\A\.github/workflows/[a-z][a-z0-9-]*\.yml\z~', $scope['behavior_workflow']) !== 1
            || !is_file($root . '/' . $scope['behavior_workflow'])
            || !is_string($scope['reason'] ?? null)
            || trim($scope['reason']) === ''
        ) {
            throw new RuntimeException('Invalid or duplicate conformance scope.');
        }

        $path = $scope['path'];
        // kcli inputs take the application policy; relabeling one cannot avoid it.
        $app = is_file($root . '/' . $path . '/regenerate.sh');
        if ($app !== ($scope['kind'] === 'application')) {
            throw new RuntimeException('Scope classification disagrees with the regeneration entry point: ' . $path);
        }

        $scopes[$path] = $scope;
    }

    $paths = array_keys($scopes);
    $found = explode("\n", trim($tracked));
    sort($paths);
    sort($found);
    if ($paths === [] || $paths !== $found) {
        throw new RuntimeException('The scope catalog must match every tracked Composer scope exactly.');
    }

    return $scopes;
}

/** @return list<string> */
function applicationBlockers(array $report): array
{
    $checks = [];
    foreach ($report['checks'] as $check) {
        $name = $check['check'] ?? null;
        if (!is_string($name) || isset($checks[$name])) {
            throw new RuntimeException('Invalid or duplicate official check ID.');
        }

        $checks[$name] = $check['status'] ?? 'invalid';
    }

    $failures = [];
    foreach ([...CONFIGURATION_CHECKS, ...DECLARATION_CHECKS] as $required) {
        if (($checks[$required] ?? null) !== 'passed') {
            $failures[] = $required;
        }
    }

    if (($report['exit_code'] ?? null) !== 0) {
        $failures[] = 'official-spec-verdict';
    }

    return $failures;
}

try {
    if ($argc !== 3) {
        throw new RuntimeException('Usage: php tools/conformance-admission.php SCOPES.txt EVIDENCE_DIR');
    }

    $inventory = file_get_contents($argv[1]);
    if ($inventory === false) {
        throw new RuntimeException('Cannot read the tracked scope list.');
    }

    $scopes = readScopes(dirname(__DIR__), $inventory);
    $blocked = false;
    $rows = [];

    foreach ($scopes as $path => $scope) {
        $report = readObject($argv[2] . '/' . str_replace('/', '_', $path) . '/spec-check.json');
        if (
            ($report['command'] ?? null) !== 'spec:check'
            || ($report['specification']['version'] ?? null) !== '4.8.1'
            || !is_int($report['exit_code'] ?? null)
            || !is_array($report['checks'] ?? null)
            || $report['checks'] === []
        ) {
            throw new RuntimeException('Missing or incompatible DevKit report: ' . $path);
        }

        $application = $scope['kind'] === 'application';
        $failures = $application ? applicationBlockers($report) : [];
        $blocked = $blocked || $failures !== [];
        $rows[] = [
            'path' => $path,
            'kind' => $scope['kind'],
            'behavior_workflow' => $scope['behavior_workflow'],
            'official_exit' => $report['exit_code'],
            'application_declarative_gate' => $application ? ($failures === [] ? 'passed' : 'blocked') : 'not-an-application',
            'blockers' => $failures,
        ];
    }

    $summary = json_encode(
        ['schema_version' => 1, 'application_admission' => $blocked ? 'blocked' : 'passed-declarative-checks-only', 'scopes' => $rows],
        JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES,
    ) . "\n";

    $path = $argv[2] . '/scope-admission.json';
    if (file_put_contents($path, $summary) !== strlen($summary)) {
        throw new RuntimeException('Cannot write the admission report.');
    }

    echo $summary;
    exit($blocked ? 1 : 0);
} catch (Throwable $error) {
    fwrite(STDERR, $error->getMessage() . "\n");
    exit(2);
}
