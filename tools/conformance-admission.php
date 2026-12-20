<?php

declare(strict_types=1);

// Admission for the Examples workspace only. Never changes DevKit's official verdict.
const CONFIGURATION_CHECKS = ['root_configs', 'phpstan', 'psalm', 'php-cs-fixer', 'phpunit'];
const ARFA_CHECK = 'extra.kariricode.arfa.level';
const ASVS_CHECK = 'extra.kariricode.asvs.level';
const ARFA_UNDECLARED = 'not declared; the specification requires it';
const SCOPE_KINDS = ['application', 'lab', 'legacy-fixture', 'comparator'];

// This collector authenticates neither deployment nor owner-controlled
// evidence. Keep declaration checks visibly distinct from release approval.
const RELEASE_EVIDENCE_NOT_ASSESSED = [
    'kariricode-p5-runtime' => 'Correlated traces, metrics, logs and profiles on the target runtime.',
    'asvs-applicability-and-tests' => 'Reviewed, versioned requirement-to-test map for the application boundary.',
    'g6-owner-security-verdict' => 'Complete owner-configured provider verdict bound to the candidate, plus the fail-closed suite.',
];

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

/**
 * @return array{blockers: list<string>, arfa_declaration: string}
 */
function assessApplication(array $report, bool $optional): array
{
    $checks = [];
    foreach ($report['checks'] as $check) {
        $name = $check['check'] ?? null;
        $status = $check['status'] ?? null;
        if (!is_string($name) || isset($checks[$name]) || !in_array($status, ['passed', 'warning', 'failed', 'incomplete'], true)) {
            throw new RuntimeException('Invalid or duplicate official check.');
        }

        $checks[$name] = $check;
    }

    $arfa = $checks[ARFA_CHECK] ?? [];
    $undeclared = ($arfa['status'] ?? null) === 'failed' && ($arfa['message'] ?? null) === ARFA_UNDECLARED;
    $waiveMissing = $optional && $undeclared && $report['exit_code'] === 1;
    $failures = [];
    foreach ([...CONFIGURATION_CHECKS, ASVS_CHECK, ARFA_CHECK] as $required) {
        if ($required === ARFA_CHECK && $waiveMissing) {
            continue;
        }
        if (($checks[$required]['status'] ?? null) !== 'passed') {
            $failures[] = $required;
        }
    }

    $otherOfficialFailure = false;
    foreach ($checks as $name => $check) {
        if (in_array($check['status'], ['failed', 'incomplete'], true) && !($name === ARFA_CHECK && $waiveMissing)) {
            $otherOfficialFailure = true;
        }
    }
    if ($otherOfficialFailure || ($report['exit_code'] !== 0 && !$waiveMissing)) {
        $failures[] = 'official-spec-verdict';
    }

    return [
        'blockers' => $failures,
        'arfa_declaration' => match (true) {
            ($arfa['status'] ?? null) === 'passed' => 'checked',
            $waiveMissing => 'not-claimed',
            default => 'blocked',
        },
    ];
}

try {
    $option = $argv[3] ?? '--arfa=required';
    if (!in_array($argc, [3, 4], true) || !in_array($option, ['--arfa=required', '--arfa=optional'], true)) {
        throw new RuntimeException('Usage: php tools/conformance-admission.php SCOPES.txt EVIDENCE_DIR [--arfa=required|optional]');
    }
    $optional = $option === '--arfa=optional';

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
        $verdict = $application ? assessApplication($report, $optional) : ['blockers' => [], 'arfa_declaration' => 'not-an-application'];
        $failures = $verdict['blockers'];
        $blocked = $blocked || $failures !== [];
        $rows[] = [
            'path' => $path,
            'kind' => $scope['kind'],
            'behavior_workflow' => $scope['behavior_workflow'],
            'official_exit' => $report['exit_code'],
            'arfa_declaration' => $verdict['arfa_declaration'],
            'application_declarative_gate' => $application ? ($failures === [] ? 'passed' : 'blocked') : 'not-an-application',
            'blockers' => $failures,
        ];
    }

    $summary = json_encode(
        [
            'schema_version' => 1,
            'arfa_requirement' => $optional ? 'optional' : 'required',
            'application_admission' => $blocked ? 'blocked' : 'passed-declarative-checks-only',
            'release_certification' => 'not-established',
            'release_evidence_not_assessed' => RELEASE_EVIDENCE_NOT_ASSESSED,
            'scopes' => $rows,
        ],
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
