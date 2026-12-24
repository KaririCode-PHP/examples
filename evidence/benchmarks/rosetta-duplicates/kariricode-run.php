<?php
declare(strict_types=1);
require __DIR__.'/baseline.php';
require __DIR__.'/Candidate.php';
require __DIR__.'/vendor/autoload.php';

use App\Crm\DuplicateFinder;
use KaririCode\DependencyInjection\Core\Container;
use KaririCode\Queue\Contract\Job;
use KaririCode\Queue\Contract\JobHandler;
use KaririCode\Queue\Core\JobEnvelope;
use KaririCode\Queue\Core\JobQueue;
use KaririCode\Queue\Provider\QueueServiceProvider;
use Study\KaririCode\Candidate;
use KaririCode\Queue\ValueObject\QueueConfiguration;

final readonly class FindDuplicates implements Job
{
    public function __construct(public string $mode) {}
}
final class FindDuplicatesHandler implements JobHandler
{
    public array $report = [];
    public function __construct(private readonly Dataset $dataset) {}
    public function handle(Job $job, JobEnvelope $envelope): void
    {
        if (!$job instanceof FindDuplicates) {
            fwrite(STDERR, "Unexpected benchmark job\n");
            exit(1);
        }
        $names = $this->dataset->names(20000);
        $finder = $job->mode === 'original' ? new DuplicateFinder() : new Candidate($job->mode);
        $this->report = measure('KaririCode '.$job->mode, $finder->find(...), $names);
        if ($finder instanceof Candidate) {
            $this->report += ['evaluated' => $finder->evaluated, 'pruned' => $finder->pruned];
        }
    }
}
$container = new Container();
$container->singleton(Dataset::class);
$container->singleton(FindDuplicatesHandler::class);
$container->singleton(JobQueue::class, static fn(): JobQueue => QueueServiceProvider::create(config: new QueueConfiguration(jobTimeoutSeconds: 300.0)));
$queue = $container->get(JobQueue::class);
$handler = $container->get(FindDuplicatesHandler::class);
$queue->registerHandler(FindDuplicates::class, $handler);
$mode = $argv[1] ?? 'indexed';
if (!in_array($mode, ['original', 'memo', 'bitset', 'optimized', 'indexed'], true)) {
    fwrite(STDERR, "Unknown benchmark mode\n");
    exit(1);
}
$start = hrtime(true);
$queue->dispatch(new FindDuplicates($mode));
$result = $queue->processNext();
if ($result === null || !$result->success || $handler->report === []) {
    fwrite(STDERR, "Queue did not acknowledge successful execution\n");
    exit(1);
}
echo json_encode($handler->report + ['job_total_seconds' => (hrtime(true) - $start) / 1e9, 'queue_success' => true]), PHP_EOL;
