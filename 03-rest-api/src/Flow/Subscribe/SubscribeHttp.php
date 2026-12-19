<?php

declare(strict_types=1);

namespace App\Flow\Subscribe;

use KaririCode\Exception\Failure;
use KaririCode\Framework\Core\Flow\Flow;
use KaririCode\Framework\Core\Flow\FlowResult;
use KaririCode\Framework\Core\Http\FlowHandler;
use KaririCode\Http\Core\Message\Response;
use KaririCode\Http\Core\Message\Stream;
use KaririCode\Http\Core\Problem\ProblemDetails;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * POST:/subscriptions: the HTTP edge of SubscribeFlow.
 *
 * The JSON body is the payload; a completed run answers 200 with the
 * stage's result as JSON, a rejected one 422 as RFC 9457 problem details.
 * Route it with kariricode/router: `(new RouteRegistry())->post('/subscriptions', SubscribeHttp::class)`,
 * with a resolver that returns SubscribeHttp::create() for that target.
 */
final readonly class SubscribeHttp
{
    private function __construct(
        private FlowHandler $handler,
    ) {
    }

    public static function create(?Flow $flow = null): self
    {
        return new self(new FlowHandler(
            flow: $flow ?? SubscribeFlow::create(),
            decode: self::decode(...),
            encode: self::encode(...),
        ));
    }

    public function __invoke(ServerRequestInterface $request): ResponseInterface
    {
        return $this->handler->handle($request);
    }

    /** @return array<array-key, mixed> */
    private static function decode(ServerRequestInterface $request): array
    {
        $payload = json_decode((string) $request->getBody(), true);

        return \is_array($payload) ? $payload : [];
    }

    private static function encode(FlowResult $result): ResponseInterface
    {
        if ($result->run === null) {
            return new ProblemDetails()->encode(Failure::invalid($result));
        }

        return new Response(
            statusCode: 200,
            headers: ['Content-Type' => 'application/json; charset=utf-8'],
            body: Stream::fromString(json_encode($result->run->state->data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)),
        );
    }
}
