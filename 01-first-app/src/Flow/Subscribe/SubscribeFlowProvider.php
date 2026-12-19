<?php

declare(strict_types=1);

namespace App\Flow\Subscribe;

use KaririCode\Contract\DI\BindableContainer;
use KaririCode\Contract\DI\ServiceProvider;
use KaririCode\Contract\Result\ValidationResult;
use KaririCode\Framework\Core\Flow\Flow;
use KaririCode\Framework\Core\Pipeline\Stage;
use KaririCode\Framework\Core\Pipeline\StatePipeline;
use KaririCode\Framework\Core\Preparation\Preparation;
use KaririCode\Framework\Core\Preparation\PreparationError;
use KaririCode\Framework\Core\State\RetentionPolicy;
use KaririCode\PropertyInspector\Core\ReflectionChangeApplier;
use KaririCode\PropertyInspector\Core\ReflectionPropertyInspector;
use KaririCode\Sanitizer\Core\AttributeSanitizer;
use KaririCode\Sanitizer\Core\SanitizerEngine;
use KaririCode\Validator\Core\AttributeValidator;
use KaririCode\Validator\Core\ValidatorEngine;

/** Wires Subscribe at the application boundary, not in the business stage. */
final readonly class SubscribeFlowProvider implements ServiceProvider
{
    public const string FLOW = self::class . ':flow';

    #[\Override]
    public function register(BindableContainer $container): void
    {
        $container->bind(abstract: self::FLOW, concrete: self::fromContainer(...), singleton: true);
        $container->bind(abstract: SubscribeHttp::class, concrete: static fn (BindableContainer $services): SubscribeHttp => new SubscribeHttp(self::resolveFlow($services)), singleton: true);
        $container->bind(abstract: SubscribeConsole::class, concrete: static fn (BindableContainer $services): \KaririCode\Framework\Integration\Console\FlowCommand => SubscribeConsole::create(self::resolveFlow($services)), singleton: true);
    }

    #[\Override]
    public function boot(): void
    {
    }

    private static function resolveFlow(BindableContainer $services): Flow
    {
        $flow = $services->get(self::FLOW);
        \assert($flow instanceof Flow);

        return $flow;
    }

    private static function fromContainer(BindableContainer $services): Flow
    {
        $sanitizer = $services->get(AttributeSanitizer::class);
        $validator = $services->get(AttributeValidator::class);
        \assert($sanitizer instanceof AttributeSanitizer && $validator instanceof AttributeValidator);

        return self::compose(sanitizer: $sanitizer, validator: $validator);
    }

    /** Standalone composition for direct tests and the one-edge resource factory. */
    public static function standalone(): Flow
    {
        $inspector = new ReflectionPropertyInspector();

        return self::compose(
            sanitizer: new AttributeSanitizer(engine: new SanitizerEngine(), inspector: $inspector, applier: new ReflectionChangeApplier()),
            validator: new AttributeValidator(new ValidatorEngine(), $inspector),
        );
    }

    private static function compose(AttributeSanitizer $sanitizer, AttributeValidator $validator): Flow
    {
        return new Flow(
            preparation: new Preparation(
                sanitize: static fn (array $payload): SubscribeInput|array => self::sanitize($payload, $sanitizer),
                validate: static fn (SubscribeInput|array $clean): ValidationResult|array => $clean instanceof SubscribeInput ? $validator->validate($clean) : $clean,
                transform: static fn (mixed $clean): mixed => $clean,
                construct: static fn (mixed $ready): mixed => $ready,
            ),
            pipeline: new StatePipeline([Stage::data('handle', SubscribeFlow::handle(...))]),
            retention: RetentionPolicy::disabled(),
        );
    }

    /**
     * Reads the payload into the input, or lists the fields whose wire type is wrong.
     *
     * @param array<array-key, mixed> $payload
     *
     * @return SubscribeInput|list<PreparationError>
     */
    private static function sanitize(array $payload, AttributeSanitizer $sanitizer): SubscribeInput|array
    {
        $emailValue = $payload['email'] ?? null;
        $nameValue = $payload['name'] ?? null;

        if (! \is_string($emailValue) || ! \is_string($nameValue)) {
            return [
                ...(\is_string($emailValue) ? [] : [self::wrongType('email', $emailValue, 'text')]),
                ...(\is_string($nameValue) ? [] : [self::wrongType('name', $nameValue, 'text')]),
            ];
        }

        $input = $sanitizer->sanitize(new SubscribeInput(email: $emailValue, name: $nameValue))->object;
        \assert($input instanceof SubscribeInput);

        return $input;
    }


    private static function wrongType(string $field, mixed $value, string $expected): PreparationError
    {
        return $value === null
            ? new PreparationError(field: $field, code: 'required', message: "The {$field} is required.")
            : new PreparationError(field: $field, code: 'type', message: "The {$field} must be {$expected}.");
    }
}
