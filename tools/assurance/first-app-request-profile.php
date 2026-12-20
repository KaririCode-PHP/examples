<?php

declare(strict_types=1);

use KaririCode\Framework\Core\Http\HttpKernel;
use KaririCode\Http\Core\Message\ServerRequest;
use KaririCode\Http\Core\Message\Stream;
use KaririCode\Observability\Contract\Tracer;
use KaririCode\Observability\Provider\ObservabilityServiceProvider;

const PERIOD_MS = 5;
const REQUESTS = 3600;
const PAIRS = 12;
const PROFILE_EXTENSION = '1.2.3';
const CANDIDATE_PERIODS = [5, 20, 50];
const CPU_BUDGET_PERCENT = 3.0;
const P95_BUDGET_PERCENT = 5.0;
const RESPONSE_COVERAGE_PAIRS = 9;

/** Context exists only in this synchronous harness, never in application globals. */
final class RequestWindow
{
    public ?int $sequence = null;
    /** @var list<array{sequence: int, trace: string, span: string, observed: int}> */
    public array $samples = [];
    public int $unattributed = 0;
}

function verify(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function isKernelSample(ExcimerLogEntry $sample): bool
{
    foreach ($sample->getTrace() as $frame) {
        if (($frame['class'] ?? null) === HttpKernel::class && ($frame['function'] ?? null) === 'handle') {
            return true;
        }
    }
    return false;
}

function sampler(Tracer $tracer, RequestWindow $window, int $period): ExcimerProfiler
{
    $sampler = new ExcimerProfiler();
    $sampler->setEventType(EXCIMER_REAL);
    $sampler->setPeriod($period / 1000);
    $sampler->setMaxDepth(96);
    // Excimer 1.2.3 captures the stack then synchronously calls this callback.
    // A one-record flush avoids assigning a previously captured stack to a later request.
    $sampler->setFlushCallback(static function (ExcimerLog $log) use ($tracer, $window): void {
        foreach ($log as $sample) {
            if (!$sample instanceof ExcimerLogEntry || !isKernelSample($sample)) {
                continue;
            }
            $span = $tracer->activeSpan();
            if ($window->sequence === null || $span === null) {
                ++$window->unattributed;
                continue;
            }
            $window->samples[] = [
                'sequence' => $window->sequence,
                'trace' => $span->traceId,
                'span' => $span->spanId,
                'observed' => hrtime(true),
            ];
        }
    }, 1);

    return $sampler;
}

/** @return array{status:int,payload:string} */
function caseAt(int $sequence, bool $stratified): array
{
    $invalid = $stratified ? $sequence >= REQUESTS : $sequence % 3 === 1;

    return $invalid
        ? ['status' => 422, 'payload' => '{"email":[],"name":"Synthetic"}']
        : ['status' => 200, 'payload' => '{"email":"demo@example.invalid","name":"Synthetic"}'];
}

/** @return array{start:int,end:int,trace:string,span:string,status:int} */
function request(HttpKernel $kernel, Tracer $tracer, RequestWindow $window, int $sequence, bool $stratified = false): array
{
    $case = caseAt($sequence, $stratified);
    $span = $tracer->startSpan('assurance.subscription.request');
    $begin = hrtime(true);
    $window->sequence = $sequence;
    try {
        $response = $kernel->handle(new ServerRequest(
            'POST',
            '/subscriptions',
            ['Content-Type' => 'application/json'],
            Stream::fromString($case['payload']),
        ));
        $status = $response->getStatusCode();
        verify($case['status'] === $status, 'Unexpected subscription status.');
    } finally {
        $window->sequence = null;
        $end = hrtime(true);
        $span->end();
    }
    verify($tracer->activeSpan() === null, 'Span leaked past the HTTP request.');

    return ['start' => $begin, 'end' => $end, 'trace' => $span->traceId, 'span' => $span->spanId, 'status' => $status];
}

function processCpuUs(): int
{
    $cpu = getrusage();
    verify(is_array($cpu), 'Process CPU counters unavailable.');
    return $cpu['ru_utime.tv_sec'] * 1_000_000 + $cpu['ru_utime.tv_usec']
        + $cpu['ru_stime.tv_sec'] * 1_000_000 + $cpu['ru_stime.tv_usec'];
}

/** @param list<float|int> $items */
function percentile(array $items, float $p): float
{
    sort($items, SORT_NUMERIC);
    return (float) $items[max(0, (int) ceil(count($items) * $p) - 1)];
}

/** @param array<int, array{start:int,end:int,trace:string,span:string,status:int}> $records
 *  @return array{sampled_requests:int,sampled_200:int,sampled_422:int,unsampled_requests:int}
 */
function assertAttribution(RequestWindow $window, array $records, bool $requireBothStatuses): array
{
    verify($window->unattributed === 0, 'A kernel sample had no active request.');
    $sampled = [];
    foreach ($window->samples as $sample) {
        $sequence = $sample['sequence'];
        $record = $records[$sequence] ?? null;
        verify(
            $record !== null && $sample['trace'] === $record['trace'] && $sample['span'] === $record['span']
                && $sample['observed'] >= $record['start'] && $sample['observed'] <= $record['end'],
            'Sample assigned to the wrong HTTP request.',
        );
        $sampled[$sequence] = $record['status'];
    }
    $statuses = array_count_values($sampled);
    verify(!$requireBothStatuses || (($statuses[200] ?? 0) > 0 && ($statuses[422] ?? 0) > 0), 'Sampling did not cover both response classes.');

    return [
        'sampled_requests' => count($sampled),
        'sampled_200' => $statuses[200] ?? 0,
        'sampled_422' => $statuses[422] ?? 0,
        'unsampled_requests' => count($records) - count($sampled),
    ];
}

function runArm(bool $on, bool $negative, bool $requireBothStatuses, int $period): array
{
    $kernel = require dirname(__DIR__, 2) . '/01-first-app/config/http.php';
    verify($kernel instanceof HttpKernel, 'Expected the actual first-app HTTP kernel.');
    $provider = new ObservabilityServiceProvider(['service_name' => 'first-app-profiling-assurance']);
    $tracer = $provider->tracerFactory();
    $window = new RequestWindow();
    for ($i = 0; $i < 300; ++$i) {
        request($kernel, $tracer, $window, $i);
    }

    // Attribution proof uses a fixed consecutive window for each status.
    // Do not give the shorter 422 path only every third chance to be sampled.
    // The performance arms keep the original interleaved workload and size.
    $stratified = $requireBothStatuses || $negative;
    $requestCount = $stratified ? 2 * REQUESTS : REQUESTS;
    $sampler = $on ? sampler($tracer, $window, $period) : null;
    $records = [];
    $durations = [];
    $cpu = processCpuUs();
    $wall = hrtime(true);
    $sampler?->start();
    try {
        for ($i = 0; $i < $requestCount; ++$i) {
            $record = request($kernel, $tracer, $window, $i, $stratified);
            $records[$i] = $record;
            $durations[] = ($record['end'] - $record['start']) / 1000;
        }
    } finally {
        $sampler?->stop();
        $sampler?->clearFlushCallback();
    }
    $elapsed = (hrtime(true) - $wall) / 1000;
    $cpu = processCpuUs() - $cpu;

    if ($negative) {
        verify($window->samples !== [], 'No native sample for the negative control.');
        $other = ($window->samples[0]['sequence'] + 1) % $requestCount;
        $window->samples[0]['span'] = $records[$other]['span'];
    }

    verify(count(array_unique(array_column($records, 'trace'))) === $requestCount, 'Two requests shared a trace.');
    $coverage = $on ? assertAttribution($window, $records, $requireBothStatuses) : ['sampled_requests' => 0, 'unsampled_requests' => $requestCount];

    $statuses = $stratified ? array_count_values(array_column($records, 'status')) : [];

    return [
        'requests' => $requestCount,
        ...($stratified ? ['responses_200' => $statuses[200] ?? 0, 'responses_422' => $statuses[422] ?? 0] : []),
        'wall_us' => $elapsed,
        'cpu_us' => $cpu,
        'p50_us' => percentile($durations, 0.50),
        'p95_us' => percentile($durations, 0.95),
        'p99_us' => percentile($durations, 0.99),
        'native_kernel_records' => count($window->samples),
        ...$coverage,
    ];
}

function childArm(string $mode, int $period): array
{
    $out = tmpfile();
    $err = tmpfile();
    verify(is_resource($out) && is_resource($err), 'Cannot create private output files.');
    $pipes = [];
    $child = proc_open([PHP_BINARY, __FILE__, $mode, (string) $period], [0 => ['file', '/dev/null', 'r'], 1 => $out, 2 => $err], $pipes);
    verify(is_resource($child), 'Cannot start benchmark arm.');
    $exit = proc_close($child);
    rewind($out);
    rewind($err);
    $body = stream_get_contents($out);
    $failure = stream_get_contents($err);
    fclose($out);
    fclose($err);
    verify($exit === 0 && is_string($body), 'Benchmark arm failed: ' . $failure);
    return json_decode($body, true, flags: JSON_THROW_ON_ERROR);
}

function benchmark(int $period): array
{
    $pairs = [];
    $deltas = [];
    $fields = ['cpu_us', 'wall_us', 'p50_us', 'p95_us', 'p99_us'];
    for ($i = 0; $i < PAIRS; ++$i) {
        $order = $i % 2 === 0 ? ['off', 'on'] : ['on', 'off'];
        $record = ['order' => $order];
        foreach ($order as $mode) {
            $record[$mode] = childArm($mode, $period);
        }
        verify($record['on']['requests'] === $record['off']['requests'], 'Measured workloads differed.');
        foreach ($fields as $field) {
            verify($record['off'][$field] > 0, 'Invalid baseline metric.');
            $deltas[$field][] = ($record['on'][$field] / $record['off'][$field] - 1) * 100;
        }
        $pairs[] = $record;
    }
    $summary = [];
    foreach ($deltas as $field => $values) {
        sort($values, SORT_NUMERIC);
        $middle = intdiv(count($values), 2);
        $summary[$field] = ['paired_median_percent' => ($values[$middle - 1] + $values[$middle]) / 2, 'min_percent' => min($values), 'max_percent' => max($values)];
    }

    return ['period_ms' => $period, 'method' => 'AB/BA fresh CLI processes, real PSR-15 kernel, 300 warmup requests per arm', 'pairs' => $pairs, 'summary' => $summary];
}

/** Resample paired deltas, never the individual requests inside an arm. */
function medianUpperBound(array $deltas): float
{
    $rng = new Random\Randomizer(new Random\Engine\Mt19937(34175));
    $medians = [];
    $n = count($deltas);
    for ($draw = 0; $draw < 4096; ++$draw) {
        $resampled = [];
        for ($i = 0; $i < $n; ++$i) {
            $resampled[] = $deltas[$rng->getInt(0, $n - 1)];
        }
        sort($resampled, SORT_NUMERIC);
        $middle = intdiv($n, 2);
        $medians[] = ($resampled[$middle - 1] + $resampled[$middle]) / 2;
    }

    return percentile($medians, 0.95);
}

/** Candidate qualification only: a local result can never turn on app profiling. */
function evaluateCandidate(array $experiment): array
{
    $cpu = [];
    $p95 = [];
    $both = 0;
    $sampled = 0;
    foreach ($experiment['pairs'] as $pair) {
        $base = $pair['off'];
        $variant = $pair['on'];
        $cpu[] = ($variant['cpu_us'] / $base['cpu_us'] - 1) * 100;
        $p95[] = ($variant['p95_us'] / $base['p95_us'] - 1) * 100;
        $sampled += $variant['sampled_requests'];
        if ($variant['sampled_200'] > 0 && $variant['sampled_422'] > 0) {
            ++$both;
        }
    }

    $cpuUpper = medianUpperBound($cpu);
    $p95Upper = medianUpperBound($p95);
    $reasons = [];
    if ($cpuUpper > CPU_BUDGET_PERCENT) {
        $reasons[] = 'CPU budget not demonstrated';
    }
    if ($p95Upper > P95_BUDGET_PERCENT) {
        $reasons[] = 'p95 budget not demonstrated';
    }
    if ($both < RESPONSE_COVERAGE_PAIRS) {
        $reasons[] = 'insufficient sampled response diversity';
    }

    return [
        'period_ms' => $experiment['period_ms'],
        'cpu_upper_percent' => $cpuUpper,
        'p95_upper_percent' => $p95Upper,
        'pairs_with_both_responses_sampled' => $both,
        'sampled_requests' => $sampled,
        'qualifies_for_target_canary' => $reasons === [],
        'reasons' => $reasons,
        'measurement' => $experiment,
    ];
}

function recommend(): array
{
    $results = [];
    $candidate = null;
    foreach (CANDIDATE_PERIODS as $period) {
        $result = evaluateCandidate(benchmark($period));
        $results[] = $result;
        if ($result['qualifies_for_target_canary'] && ($candidate === null || $result['sampled_requests'] > $candidate['sampled_requests'])) {
            $candidate = $result;
        }
    }

    return [
        'runtime_default' => 'off',
        'recommendation' => $candidate === null ? 'on-demand-diagnostics-only' : 'review-target-runtime-canary',
        'candidate_period_ms' => $candidate['period_ms'] ?? null,
        'budgets' => ['cpu_upper_percent' => CPU_BUDGET_PERCENT, 'p95_upper_percent' => P95_BUDGET_PERCENT, 'minimum_response_coverage_pairs' => RESPONSE_COVERAGE_PAIRS, 'paired_bootstrap_draws' => 4096],
        'results' => $results,
    ];
}

try {
    verify(extension_loaded('excimer') && phpversion('excimer') === PROFILE_EXTENSION, 'Excimer 1.2.3 is required.');
    $mode = $argv[1] ?? 'proof';
    $period = $argv[2] ?? (string) PERIOD_MS;
    verify($argc <= 3 && in_array($mode, ['proof', 'negative', 'benchmark', 'recommend', 'on', 'off'], true), 'Unknown profiling mode.');
    verify(in_array($period, ['5', '20', '50'], true), 'Use a configured profiling period: 5, 20 or 50 ms.');
    require dirname(__DIR__, 2) . '/01-first-app/vendor/autoload.php';
    $result = match ($mode) {
        'recommend' => recommend(),
        'benchmark' => benchmark((int) $period),
        default => runArm($mode !== 'off', $mode === 'negative', $mode === 'proof', (int) $period),
    };
    $metadata = ['php' => PHP_VERSION, 'excimer' => phpversion('excimer')];
    if ($mode !== 'recommend') {
        $metadata['period_ms'] = (int) $period;
    }
    echo json_encode([...$metadata, ...$result], JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT) . "\n";
} catch (Throwable $error) {
    fwrite(STDERR, $error->getMessage() . "\n");
    exit(2);
}
