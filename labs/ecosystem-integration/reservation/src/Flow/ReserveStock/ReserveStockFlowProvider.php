<?php

declare(strict_types=1);

namespace App\Flow\ReserveStock;

use App\Stock\Clients;
use KaririCode\Authenticator\Integration\HttpAuthenticationMiddleware;
use KaririCode\Configurator\Configuration;
use KaririCode\Contract\DI\BindableContainer;
use KaririCode\Contract\DI\ServiceProvider;
use KaririCode\Contract\Result\ValidationResult;
use KaririCode\Framework\Core\Flow\Flow;
use KaririCode\Framework\Core\Pipeline\Stage;
use KaririCode\Framework\Core\Pipeline\StatePipeline;
use KaririCode\Framework\Core\Preparation\Preparation;
use KaririCode\Framework\Core\Preparation\PreparationError;
use KaririCode\Framework\Core\State\RetentionPolicy;
use KaririCode\Framework\Integration\Console\FlowCommand;
use KaririCode\Framework\Integration\Queue\FlowJobHandler;
use KaririCode\Idempotency\Exception\InvalidKeyException;
use KaririCode\Idempotency\ValueObject\IdempotencyKey;
use KaririCode\Sanitizer\Core\AttributeSanitizer;
use KaririCode\Validator\Core\AttributeValidator;

/** One flow, and its three edges. */
final readonly class ReserveStockFlowProvider implements ServiceProvider
{
    #[\Override]
    public function register(BindableContainer $container): void
    {
        $flow = self::class . ':flow';
        $container->bind(abstract: $flow, concrete: self::flow(...), singleton: true);
        $container->bind(abstract: ReserveStockHttp::class, concrete: static fn(BindableContainer $services): ReserveStockHttp => new ReserveStockHttp(
            flow: self::service($services, Flow::class, $flow),
            authentication: self::service($services, HttpAuthenticationMiddleware::class),
        ), singleton: true);
        $container->bind(abstract: ReserveStockConsole::class, concrete: static fn(BindableContainer $services): FlowCommand => ReserveStockConsole::create(
            flow: self::service($services, Flow::class, $flow),
            clients: self::service($services, Clients::class),
            settings: self::service($services, Configuration::class),
        ), singleton: true);
        $container->bind(abstract: ReserveStockJob::HANDLER, concrete: static fn(BindableContainer $services): FlowJobHandler => ReserveStockJob::handler(
            flow: self::service($services, Flow::class, $flow),
            clients: self::service($services, Clients::class),
        ), singleton: true);
    }

    #[\Override]
    public function boot(): void {}

    private static function flow(BindableContainer $services): Flow
    {
        $sanitizer = self::service($services, AttributeSanitizer::class);
        $validator = self::service($services, AttributeValidator::class);
        $rule = self::service($services, ReserveStockFlow::class);

        return new Flow(
            preparation: new Preparation(
                sanitize: static fn(ReservationRequest $request): ReserveStockCall|array => self::sanitize($request, $sanitizer),
                validate: static fn(ReserveStockCall|array $clean): ValidationResult|array => $clean instanceof ReserveStockCall ? $validator->validate($clean->input) : $clean,
                transform: static fn(mixed $clean): mixed => $clean,
                construct: static fn(mixed $ready): mixed => $ready,
            ),
            pipeline: new StatePipeline([Stage::data('authorize', $rule->authorize(...)), Stage::data('reserve', $rule->reserve(...))]),
            retention: RetentionPolicy::disabled(),
        );
    }

    /**
     * The call, or the fields that cannot be read.
     *
     * @return ReserveStockCall|list<PreparationError>
     */
    private static function sanitize(ReservationRequest $request, AttributeSanitizer $sanitizer): ReserveStockCall|array
    {
        $sku = $request->payload['sku'] ?? null;
        $quantity = $request->payload['quantity'] ?? null;
        $key = self::key($request->key);

        if (! \is_string($sku) || ! \is_int($quantity) || $key instanceof PreparationError) {
            return [
                ...(\is_string($sku) ? [] : [self::wrongType('sku', $sku, 'text')]),
                ...(\is_int($quantity) ? [] : [self::wrongType('quantity', $quantity, 'a whole number')]),
                ...($key instanceof PreparationError ? [$key] : []),
            ];
        }

        $input = $sanitizer->sanitize(new ReserveStockInput(sku: $sku, quantity: $quantity))->object;
        \assert($input instanceof ReserveStockInput);

        return new ReserveStockCall(caller: $request->caller, key: $key, input: $input);
    }

    private static function key(string $value): IdempotencyKey|PreparationError
    {
        try {
            return new IdempotencyKey($value);
        } catch (InvalidKeyException) {
            return new PreparationError(field: 'key', code: 'key', message: 'The idempotency key must have 16 to 255 letters, digits, "-", ".", "_" or "~".');
        }
    }

    private static function wrongType(string $field, mixed $value, string $expected): PreparationError
    {
        return $value === null
            ? new PreparationError(field: $field, code: 'required', message: "The {$field} is required.")
            : new PreparationError(field: $field, code: 'type', message: "The {$field} must be {$expected}.");
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $type
     *
     * @return T
     */
    private static function service(BindableContainer $services, string $type, ?string $id = null): object
    {
        $service = $services->get($id ?? $type);
        \assert($service instanceof $type);

        return $service;
    }
}
