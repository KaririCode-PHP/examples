<?php

declare(strict_types=1);

use KaririCode\PropertyInspector\Core\ReflectionPropertyInspector;
use KaririCode\Validator\Attribute\Validate;
use KaririCode\Validator\Core\{AttributeValidator, ValidatorEngine};
use KaririCode\Framework\Core\Pipeline\Stage;
use KaririCode\Framework\Core\Pipeline\StatePipeline;
use KaririCode\Framework\Core\State\PayloadState;
use KaririCode\Framework\Core\State\RetentionPolicy;
use KaririCode\Http\Core\Message\Response;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

final readonly class Quantity
{
    public const int MAX = 100;

    private function __construct(
        #[Validate(['range', ['min'=>1, 'max'=>self::MAX]])]
        public int $quantity,
    ) {}

    public static function decode(int $value): ?self
    {
        static $validator = new AttributeValidator(new ValidatorEngine(), new ReflectionPropertyInspector());
        $quantity = new self($value);
        return $validator->validate($quantity)->isValid() ? $quantity : null;
    }
}

final readonly class Price
{
    public function __construct(public int $totalCentavos) {}
}

final readonly class CalculatePrice
{
    public function __construct(private Closure $action) {}

    public static function standard(int $quantity): int
    {
        return 1250 * $quantity;
    }

    public function handle(Quantity $input): Price
    {
        return new Price(($this->action)($input->quantity));
    }
}

final class QuoteTransport
{
    public const array ERRORS = [
        400 => 'Malformed JSON', 405 => 'Method not allowed', 406 => 'Expected JSON response',
        415 => 'Expected JSON request', 422 => 'Invalid quantity', 500 => 'Operation failed',
    ];

    public function invoke(Closure $action, string $body, string $method = 'POST',
        string $type = 'application/json', string $accept = '*/*', string $channel = 'console',
        ?Closure $sink = null, ?Closure $encoder = null): ResponseInterface
    {
        $start = hrtime(true);
        $phase = 'decode';
        $times = [];
        $status = 500;
        try {
            $input = $this->decode($method, $type, $accept, $body);
            if (is_int($input)) {
                $status = $input;
                return self::problem($status);
            }
            $times['decode'] = hrtime(true) - $start;
            $phase = 'run';
            $pipeline = new StatePipeline([Stage::data('price', (new CalculatePrice($action))->handle(...))]);
            $run = $pipeline->run(PayloadState::create($input, RetentionPolicy::disabled()));
            $times['pipeline'] = $run->durationNs;
            $times['run'] = hrtime(true) - $start - $times['decode'];
            $phase = 'encode';
            $json = $encoder === null ? json_encode($run->state->data, JSON_THROW_ON_ERROR) : $encoder($run->state->data);
            $response = new Response(200, '', ['Content-Type' => 'application/json'], \KaririCode\Http\Core\Message\Stream::fromString($json));
            $status = 200;
            return $response;
        } catch (Throwable) {
            return self::problem(500);
        } finally {
            $elapsed = hrtime(true) - $start;
            $times[$phase] = $elapsed - ($times['decode'] ?? 0) - ($times['run'] ?? 0);
            try {
                $sink?->__invoke(['transport' => $channel === 'http' ? 'http' : 'console',
                    'status' => $status, 'phase' => $phase, 'elapsedNs' => $elapsed, 'phasesNs' => $times]);
            } catch (Throwable) {
                // An optional exporter cannot replace the transport response.
            }
        }
    }

    private function decode(string $method, string $type, string $accept, string $body): Quantity|int
    {
        if ($method !== 'POST') {
            return 405;
        }
        if (strtolower(trim(explode(';', $type)[0])) !== 'application/json') {
            return 415;
        }
        if (!$this->acceptsJson($accept)) {
            return 406;
        }
        try {
            $data = json_decode($body, false, 32, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return 400;
        }
        if (!$data instanceof stdClass || array_keys((array) $data) !== ['quantity']
            || !is_int($data->quantity)) {
            return 422;
        }
        return Quantity::decode($data->quantity) ?? 422;
    }

    private function acceptsJson(string $accept): bool
    {
        $weights = [];
        foreach (explode(',', strtolower($accept)) as $part) {
            $parts = array_map('trim', explode(';', $part));
            $media = array_shift($parts);
            $weights[$media] = 1;
            foreach ($parts as $param) {
                if (str_starts_with($param, 'q=')) {
                    $weights[$media] = (float) substr($param, 2);
                }
            }
        }
        return ($weights['application/json'] ?? $weights['application/*'] ?? $weights['*/*'] ?? 0) > 0;
    }

    public static function problem(int $status): Response
    {
        $headers = ['Content-Type' => 'application/problem+json'];
        if ($status === 405) {
            $headers['Allow'] = 'POST';
        }
        return new Response($status, '', $headers, \KaririCode\Http\Core\Message\Stream::fromString(json_encode(['status' => $status, 'title' => self::ERRORS[$status]], JSON_THROW_ON_ERROR)));
    }
}

final readonly class OperationRouter implements RequestHandlerInterface
{
    public function __construct(private Orders $orders, private QuoteTransport $transport,
        private Closure $resolve, private Closure $language, private ?Closure $sink = null,
        private ?OrderAccess $access = null, private array $operations = []) {}

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $path = $request->getUri()->getPath();
        if ($this->access !== null && $path !== '/health') {
            return $this->access->http($request, $this->operations[$path] ?? '', fn() => $this->dispatch($request));
        }
        return $this->dispatch($request);
    }

    private function dispatch(ServerRequestInterface $request): ResponseInterface
    {
        $action = ($this->resolve)($request->getUri()->getPath());
        if ($action === null) {
            return $this->orders->handle($request);
        }
        $response = $this->transport->invoke($action, (string) $request->getBody(), $request->getMethod(),
            $request->getHeaderLine('Content-Type'), $request->getHeaderLine('Accept') ?: '*/*', 'http', $this->sink);
        $requested = str_replace('-', '_', $request->getHeaderLine('Accept-Language'));
        $locale = ($this->language)(in_array($requested, ['pt_BR', 'en_US'], true) ? $requested : null);
        return $response->withHeader('Content-Language', str_replace('_', '-', $locale))->withHeader('Vary', 'Accept-Language');
    }
}
