<?php

declare(strict_types=1);

use KaririCode\Contract\Exception\ResourceExhausted;
use KaririCode\Contract\Resilience\CallNotPermittedException;
use KaririCode\Framework\Exception\FlowException;
use KaririCode\Framework\Core\Flow\Flow;
use KaririCode\Framework\Core\Http\HttpKernel;
use KaririCode\Framework\Core\Pipeline\ErrorAction;
use KaririCode\Framework\Core\Pipeline\ErrorStrategy;
use KaririCode\Framework\Core\Pipeline\Stage;
use KaririCode\Framework\Core\Pipeline\StatePipeline;
use KaririCode\Http\Core\Middleware\ProblemDetailsMiddleware;
use KaririCode\Http\Core\Message\Response;
use KaririCode\Http\Core\Message\ServerRequest;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

require __DIR__ . '/vendor/autoload.php';
require __DIR__ . '/quote.php';
require __DIR__ . '/outcomes.php';

final class QuotaExceeded extends RuntimeException implements ResourceExhausted
{
    public ?int $retryAfterSeconds = 15;
}

final class OpenCircuit extends RuntimeException implements CallNotPermittedException
{
    public ?int $retryAfterSeconds = 30;
}

final class OrderProbe implements RequestHandlerInterface
{
    public int $writes = 0;

    public function __construct(private Closure $run) {}

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        return orderResponse($this->run, function (mixed $data): ResponseInterface {
            ++$this->writes;

            return new Response(201);
        });
    }
}

function checkOrder(Closure $run, int $status, ?int $retry = null): ?Throwable
{
    $reports = [];
    $handler = new OrderProbe($run);
    $middleware = new ProblemDetailsMiddleware(report: static function (Throwable $error) use (&$reports): void {
        $reports[] = $error;
    });
    $response = (new HttpKernel($handler, [$middleware]))->handle(new ServerRequest('POST', '/orders'));
    $body = (string) $response->getBody();
    if ($response->getStatusCode() !== $status || $handler->writes !== (int) ($status === 201)
        || count($reports) !== (int) ($status >= 500) || str_contains($body, 'private-detail')
        || $response->getHeaderLine('Retry-After') !== (string) $retry) {
        throw new RuntimeException("Unexpected outcome for $status");
    }
    if ($status !== 201) {
        $problem = json_decode($body, true, flags: JSON_THROW_ON_ERROR);
        if ($problem['status'] !== $status || $response->getHeaderLine('Content-Type') !== 'application/problem+json'
            || ($status === 422 && array_column($problem['errors'], 'pointer') !== ['#/label', '#/quantity'])) {
            throw new RuntimeException("Invalid problem details for $status");
        }
    }

    return $reports[0] ?? null;
}

$base = quoteFlow();
$input = new QuoteInput('Order', 1);
checkOrder(fn() => $base->run($input), 201);
checkOrder(fn() => $base->run(new QuoteInput(' ', 0)), 422);
checkOrder(fn() => throw new MissingOrder('private-detail'), 404);
checkOrder(fn() => throw new QuotaExceeded('private-detail'), 429, 15);
checkOrder(fn() => throw new OpenCircuit('private-detail'), 503, 30);

foreach ([
    [new MissingOrder('private-detail'), ErrorStrategy::FailFast, 404],
    [new StaleOrder('private-detail'), ErrorStrategy::FailFast, 409],
    [new RuntimeException('private-detail', 0, new MissingOrder()), ErrorStrategy::FailFast, 500],
    [new RuntimeException('private-detail'), ErrorStrategy::Accumulate, 500],
    [new RuntimeException('private-detail'), ErrorStrategy::Custom, 500],
] as [$cause, $strategy, $status]) {
    $pipeline = new StatePipeline(
        [Stage::data('reserve', static fn() => throw $cause)],
        $strategy,
        $strategy === ErrorStrategy::Custom ? static fn() => ErrorAction::Skip : null,
    );
    $flow = new Flow($base->preparation, $pipeline, $base->retention);
    $reported = checkOrder(fn() => $flow->run($input), $status);
    if ($strategy === ErrorStrategy::FailFast && $status === 500
        && (!$reported instanceof FlowException || $reported->getPrevious() !== $cause || !$reported->state?->hasErrors())) {
        throw new RuntimeException('Lost original stage failure');
    }
}
echo "Order outcome checks passed.\n";
