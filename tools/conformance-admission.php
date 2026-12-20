<?php

declare(strict_types=1);

// Admission for the Examples workspace only. Never changes DevKit's official verdict.
const RESULTS_HEADER = "package\tmanifest\taudit\tsbom\tspec_check\tasvs_automated";
const CONFIGURATION_CHECKS = ['root_configs', 'phpstan', 'psalm', 'php-cs-fixer', 'phpunit'];
const ARFA_CHECK = 'extra.kariricode.arfa.level';
const ASVS_CHECK = 'extra.kariricode.asvs.level';
const ARFA_UNDECLARED = 'not declared; the specification requires it';
const SCOPE_KINDS = ['application', 'lab', 'legacy-fixture', 'comparator'];

// Local command exits are not an independently authenticated release attestation.
const RELEASE_EVIDENCE_NOT_ASSESSED = [
    'kariricode-p5-runtime' => 'Correlated traces, metrics, logs and profiles on the target runtime.',
    'asvs-applicability-and-tests' => 'Reviewed, versioned requirement-to-test map for the application boundary.',
    'g6-owner-security-verdict' => 'Independently verified owner evidence bound to the candidate, not just the local command exit.',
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

/** @param array<string, array<string, mixed>> $scopes
 * @return array<string, array{manifest: int, audit: int, sbom: int, spec: int, security: int|null}>
 */
function readGateResults(string $path, array $scopes): array
{
    $raw = file_get_contents($path, length: 65_537);
    if ($raw === false || strlen($raw) > 65_536) {
        throw new RuntimeException('Missing or oversized command results.');
    }

    $lines = explode("\n", rtrim($raw, "\n"));
    if (array_shift($lines) !== RESULTS_HEADER) {
        throw new RuntimeException('Invalid command results header.');
    }

    $rows = [];
    foreach ($lines as $line) {
        $fields = explode("\t", $line);
        $scope = $fields[0];
        if (count($fields) !== 6 || !isset($scopes[$scope]) || isset($rows[$scope])) {
            throw new RuntimeException('Invalid, unknown or duplicate command results row.');
        }

        $security = $fields[5];
        $application = $scopes[$scope]['kind'] === 'application';
        if ($application === ($security === 'not-an-application')) {
            throw new RuntimeException('Security result disagrees with the reviewed scope classification.');
        }

        $rows[$scope] = [
            'manifest' => readExitCode($fields[1]),
            'audit' => readExitCode($fields[2]),
            'sbom' => readExitCode($fields[3]),
            'spec' => readExitCode($fields[4]),
            'security' => $application ? readExitCode($security) : null,
        ];
    }
    if (array_diff_key($scopes, $rows) !== []) {
        throw new RuntimeException('Command results do not cover every inventoried scope.');
    }

    return $rows;
}

function readExitCode(string $value): int
{
    if (preg_match('/\A(?:0|[1-9][0-9]{0,2})\z/', $value) !== 1 || (int) $value > 255) {
        throw new RuntimeException('Invalid command exit status.');
    }

    return (int) $value;
}

function securityStatus(?int $exit): string
{
    return match ($exit) {
        null => 'not-an-application',
        0 => 'passed-local-checks',
        1 => 'failed',
        default => 'incomplete',
    };
}

/** @return array<string, array<string, mixed>> */
function officialChecks(array $rows): array
{
    $checks = [];
    foreach ($rows as $check) {
        $name = $check['check'] ?? null;
        $status = $check['status'] ?? null;
        if (!is_array($check) || !is_string($name) || $name === '' || isset($checks[$name])
            || !in_array($status, ['passed', 'warning', 'failed', 'incomplete'], true)) {
            throw new RuntimeException('Invalid or duplicate official check.');
        }
        $checks[$name] = $check;
    }

    return $checks;
}

/**
 * @return array{blockers: list<string>, arfa_declaration: string}
 */
function assessApplication(array $checks, int $exit, bool $optional): array
{
    $arfa = $checks[ARFA_CHECK] ?? [];
    $undeclared = ($arfa['status'] ?? null) === 'failed' && ($arfa['message'] ?? null) === ARFA_UNDECLARED;
    $waiveMissing = $optional && $undeclared && $exit === 1;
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
    if ($otherOfficialFailure || ($exit !== 0 && !$waiveMissing)) {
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

/** Non-application configuration failures are diagnostics; a missing verdict is not. */
function scopeDiagnosticComplete(array $checks, int $exit): bool
{
    $statuses = array_column($checks, 'status');

    return in_array($exit, [0, 1], true)
        && !in_array('incomplete', $statuses, true)
        && (($exit === 1) === in_array('failed', $statuses, true));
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
    $results = readGateResults($argv[2] . '/results.tsv', $scopes);
    $blocked = false;
    $applicationsBlocked = false;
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

        $result = $results[$path];
        if ($report['exit_code'] !== $result['spec']) {
            throw new RuntimeException('Specification report disagrees with the recorded command exit: ' . $path);
        }

        $application = $scope['kind'] === 'application';
        $checks = officialChecks($report['checks']);
        $verdict = $application ? assessApplication($checks, $result['spec'], $optional) : ['blockers' => [], 'arfa_declaration' => 'not-an-application'];
        $declarationFailures = $verdict['blockers'];
        $failures = $declarationFailures;
        if (!$application && !scopeDiagnosticComplete($checks, $result['spec'])) {
            $failures[] = 'scope-spec-diagnostic-incomplete';
        }
        foreach (['manifest', 'audit', 'sbom'] as $control) {
            if ($result[$control] !== 0) {
                $failures[] = 'supply-chain-' . $control;
            }
        }
        $security = securityStatus($result['security']);
        if ($application && $result['security'] !== 0) {
            $failures[] = 'g6-automated-' . $security;
        }
        $blocked = $blocked || $failures !== [];
        $applicationsBlocked = $applicationsBlocked || ($application && $failures !== []);
        $rows[] = [
            'path' => $path,
            'kind' => $scope['kind'],
            'behavior_workflow' => $scope['behavior_workflow'],
            'official_exit' => $report['exit_code'],
            'arfa_declaration' => $verdict['arfa_declaration'],
            'application_declarative_gate' => $application ? ($declarationFailures === [] ? 'passed' : 'blocked') : 'not-an-application',
            'application_security_gate' => $security,
            'command_exits' => $result,
            'blockers' => $failures,
        ];
    }

    $summary = json_encode(
        [
            'schema_version' => 2,
            'arfa_requirement' => $optional ? 'optional' : 'required',
            'application_admission' => $applicationsBlocked ? 'blocked' : 'passed-local-checks-only',
            'critical_gate' => $blocked ? 'blocked' : 'passed-local-checks-only',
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
