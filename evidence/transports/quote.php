<?php

declare(strict_types=1);

use KaririCode\Framework\Core\Flow\Flow;
use KaririCode\Framework\Core\Pipeline\{Stage, StatePipeline};
use KaririCode\Framework\Core\Preparation\{Preparation, PreparationError};
use KaririCode\Framework\Core\State\RetentionPolicy;
use KaririCode\Http\Core\Message\Response;

require __DIR__ . '/vendor/autoload.php';
require __DIR__ . '/QuoteRules.php';
require __DIR__ . '/../starter/runtime/Access.php';

final class QuoteError extends RuntimeException implements KaririCode\GraphQL\Contract\ClientSafe
{
    public function clientMessage(): string { return $this->getMessage(); }
    public function extensions(): array { return ['code'=>$this->getMessage()]; }
}

final class QuoteRequest
{
    public string $phase = 'authorize';

    public function __construct(private readonly array $input) {}

    public static function validate(?QuoteFields $fields): array
    {
        return $fields?->valid() ? [] : [new PreparationError('input', 'invalid', 'Invalid quote')];
    }

    public static function unchanged(QuoteFields $fields): QuoteFields
    {
        return $fields;
    }

    public static function construct(QuoteFields $fields): QuoteRules
    {
        return QuoteRules::checked($fields) ?? throw new LogicException('Invalid quote');
    }

    public function price(QuoteRules $quote): array
    {
        $this->phase = 'run';
        return $quote->price() ?? ['missing'=>true];
    }

    public function handle(): Response
    {
        $this->phase = 'prepare';
        $flow = new Flow(
            preparation: new Preparation(
                sanitize: QuoteFields::fromWire(...),
                validate: self::validate(...),
                transform: self::unchanged(...),
                construct: self::construct(...),
            ),
            pipeline: new StatePipeline([Stage::data('price', $this->price(...))]),
            retention: RetentionPolicy::disabled(),
        );
        $result = $flow->run($this->input);
        if ($result->isRejected()) {
            return new Response(422);
        }
        $data = $result->run->state->data;
        $this->phase = 'encode';
        return isset($data['missing']) ? new Response(404)
            : new Response(200, '', [], \KaririCode\Http\Core\Message\Stream::fromString(json_encode($data, JSON_THROW_ON_ERROR)));
    }
}

function quote(string $authorization, string $tenant, array $input, string $channel): array
{
    $start = hrtime(true);
    $request = new QuoteRequest($input);
    $status = 500;
    try {
        $gate = OrderAccess::configured(new \KaririCode\Http\Core\Factory\HttpFactory(), ['buyer', 'manager']);
        $response = $gate->transport($authorization, $tenant, $request->handle(...));
        $status = $response->getStatusCode();
        if ($status !== 200) {
            throw new QuoteError(match ($status) {
                401=>'UNAUTHENTICATED', 403=>'PERMISSION_DENIED', 404=>'NOT_FOUND',
                422=>'BAD_USER_INPUT', 429=>'RESOURCE_EXHAUSTED', default=>'INTERNAL_SERVER_ERROR',
            }, $status);
        }
        return json_decode((string) $response->getBody(), true, flags: JSON_THROW_ON_ERROR);
    } finally {
        error_log(json_encode(['channel'=>$channel, 'phase'=>$request->phase, 'status'=>$status, 'ns'=>hrtime(true)-$start]));
    }
}
