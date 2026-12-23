<?php

declare(strict_types=1);

namespace App\Flow\ReserveStock;

use App\Stock\Caller;
use KaririCode\Authenticator\Integration\HttpAuthenticationMiddleware;
use KaririCode\Exception\Failure;
use KaririCode\Framework\Core\Flow\Flow;
use KaririCode\Framework\Core\Flow\FlowResult;
use KaririCode\Framework\Core\Http\FlowHandler;
use KaririCode\Http\Core\Problem\ProblemDetails;
use KaririCode\Http\Core\Message\Response;
use KaririCode\Http\Core\Message\Stream;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/** POST /reservations: the caller from X-API-Key, the key from Idempotency-Key, and the body in JSON. */
final readonly class ReserveStockHttp
{
    /** The value of Idempotency-Key: a String of RFC 9651, without the escapes that no key has. */
    private const string KEY = '/\A *"([^"\\\\]*)" *\z/';

    private FlowHandler $handler;

    public function __construct(Flow $flow, private HttpAuthenticationMiddleware $authentication)
    {
        $this->handler = new FlowHandler(flow: $flow, decode: self::decode(...), encode: self::encode(...));
    }

    public function __invoke(ServerRequestInterface $request): ResponseInterface
    {
        return $this->authentication->process($request, $this->handler);
    }

    private static function decode(ServerRequestInterface $request): ReservationRequest
    {
        /** @var mixed $payload JSON can also decode to a scalar or null. */
        $payload = json_decode((string) $request->getBody(), true);

        return new ReservationRequest(
            caller: Caller::of($request->getAttribute(HttpAuthenticationMiddleware::IDENTITY_ATTRIBUTE)),
            key: preg_match(self::KEY, $request->getHeaderLine('Idempotency-Key'), $field) === 1 ? $field[1] : '',
            payload: \is_array($payload) ? $payload : [],
        );
    }

    private static function encode(FlowResult $result): ResponseInterface
    {
        /** @var mixed $made */
        $made = $result->run?->state->data;

        return $made instanceof ReservationMade
            ? new Response(statusCode: 201, headers: ['Content-Type' => 'application/json; charset=utf-8'], body: Stream::fromString($made->toJson()))
            : new ProblemDetails()->encode(Failure::invalid($result));
    }
}
