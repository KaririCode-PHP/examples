<?php

declare(strict_types=1);

use KaririCode\Framework\Flow\Flow;
use KaririCode\Framework\Pipeline\{Stage, StatePipeline};
use KaririCode\Framework\Preparation\{Preparation, PreparationError};
use KaririCode\Framework\State\RetentionPolicy;
use Nyholm\Psr7\Response;

require __DIR__ . '/vendor/autoload.php';
require __DIR__ . '/../starter/runtime/Access.php';

final class QuoteError extends RuntimeException implements KaririCode\GraphQL\Contract\ClientSafe
{
    public function clientMessage(): string { return $this->getMessage(); }
    public function extensions(): array { return ['code'=>$this->getMessage()]; }
}

function quote(string $authorization, string $tenant, array $input, string $channel): array
{
    $start = hrtime(true);
    $phase = 'authorize';
    $status = 500;
    try {
        $gate = OrderAccess::configured(['buyer', 'manager']);
        $response = $gate->transport($authorization, $tenant, function () use ($input, &$phase) {
            $phase = 'prepare';
            $identity = static fn($value) => $value;
            $flow = new Flow(new Preparation(
                $identity,
                static fn(array $v) => count($v) === 2 && is_string($v['sku'] ?? null)
                    && preg_match('/^[A-Z0-9-]{1,32}$/D', $v['sku'])
                    && is_int($v['quantity'] ?? null) && $v['quantity'] >= 1 && $v['quantity'] <= 100
                        ? [] : [new PreparationError('input', 'invalid', 'Invalid quote')],
                $identity, $identity
            ), new StatePipeline([Stage::data('price', static function (array $v) use (&$phase) {
                $phase = 'run';
                $price = ['LIVRO-1'=>1250][$v['sku']] ?? null;
                return $price === null ? ['missing'=>true] : ['totalCentavos'=>$price * $v['quantity']];
            })]), RetentionPolicy::disabled());
            $result = $flow->run($input);
            if ($result->isRejected()) {
                return new Response(422);
            }
            $data = $result->run->state->data;
            $phase = 'encode';
            return isset($data['missing']) ? new Response(404)
                : new Response(200, [], json_encode($data, JSON_THROW_ON_ERROR));
        });
        $status = $response->getStatusCode();
        if ($status !== 200) {
            throw new QuoteError(match ($status) {
                401=>'UNAUTHENTICATED', 403=>'PERMISSION_DENIED', 404=>'NOT_FOUND',
                422=>'BAD_USER_INPUT', 429=>'RESOURCE_EXHAUSTED', default=>'INTERNAL_SERVER_ERROR',
            }, $status);
        }
        return json_decode((string) $response->getBody(), true, flags: JSON_THROW_ON_ERROR);
    } finally {
        error_log(json_encode(['channel'=>$channel, 'phase'=>$phase, 'status'=>$status, 'ns'=>hrtime(true)-$start]));
    }
}
