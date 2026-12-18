<?php

declare(strict_types=1);

use KaririCode\Contract\Exception\ClientSafe;
use KaririCode\Contract\Exception\Conflict;
use KaririCode\Contract\Exception\NotFound;
use KaririCode\Contract\Result\ValidationError;
use KaririCode\Contract\Result\ValidationResult;
use KaririCode\Exception\Failure;
use KaririCode\Framework\Exception\FlowException;
use KaririCode\Framework\Exception\FrameworkCode;
use KaririCode\Framework\Core\Flow\FlowResult;
use KaririCode\Framework\Core\Pipeline\StageOutcome;
use KaririCode\Framework\Core\Preparation\PreparationError;
use KaririCode\Http\Core\Problem\ProblemDetails;
use Psr\Http\Message\ResponseInterface;

final class MissingOrder extends RuntimeException implements NotFound, ClientSafe
{
    public function clientMessage(): string
    {
        return 'The order was not found.';
    }
}

final class StaleOrder extends RuntimeException implements Conflict {}

final readonly class InvalidField implements ValidationError
{
    public function __construct(public string $field, public string $code, public string $message) {}
}

final readonly class InvalidQuote implements ValidationResult
{
    public bool $isValid;
    public array $errors;

    /** @param non-empty-list<PreparationError> $errors */
    public function __construct(array $errors)
    {
        $this->isValid = false;
        $this->errors = array_map(
            static fn(PreparationError $error) => new InvalidField($error->field, $error->code, 'Invalid field.'),
            $errors,
        );
    }
}

/**
 * Inside ProblemDetailsMiddleware. Every configured stage is required for this
 * write. Keep persistence outside the pipeline until all results are known.
 *
 * @param Closure(): FlowResult $run
 * @param Closure(mixed): ResponseInterface $commit
 */
function orderResponse(Closure $run, Closure $commit): ResponseInterface
{
    try {
        $result = $run();
    } catch (FlowException $error) {
        $direct = $error->getPrevious();
        if ($error->errorCode === FrameworkCode::StageFailed
            && ($direct instanceof MissingOrder || $direct instanceof StaleOrder)) {
            return (new ProblemDetails())->encode(Failure::of($direct));
        }

        // Preserve the original wrapper, state and cause for the outer reporter.
        throw $error;
    }

    if ($result->isRejected()) {
        return (new ProblemDetails())->encode(Failure::invalid(new InvalidQuote($result->errors)));
    }

    $completed = $result->run;
    if ($completed === null || $completed->state->hasErrors()
        || array_any($completed->stages, static fn($stage) => $stage->outcome !== StageOutcome::Succeeded)) {
        throw new RuntimeException('A mandatory order stage failed or was skipped.');
    }

    return $commit($completed->state->data);
}
