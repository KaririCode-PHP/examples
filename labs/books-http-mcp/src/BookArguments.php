<?php

declare(strict_types=1);

namespace BooksLab;

use App\Resource\Book\BookFlow;
use App\Resource\Book\BookInput;
use KaririCode\Framework\Core\Flow\FlowResult;
use KaririCode\Framework\Core\Preparation\PreparationError;
use KaririCode\Serializer\ValueObject\JsonObject;
use ReflectionMethod;
use ReflectionParameter;

/**
 * Reads the arguments of a call into the BookInput of 05-data, whichever
 * door they came through. A name that BookInput does not declare is refused:
 * the flow of 05-data would ignore it, and a misspelled field, or a tenant
 * that the caller wrote by itself, would be lost in silence.
 */
final readonly class BookArguments
{
    /** @throws InvalidArguments */
    public static function read(JsonObject $arguments): BookInput
    {
        $flow = BookFlow::create();
        $unknown = array_diff(array_map(strval(...), array_keys($arguments->members)), self::names());

        $result = $unknown === []
            ? $flow->run($arguments->members)
            : FlowResult::rejected(errors: array_values(array_map(
                static fn(string $name): PreparationError => new PreparationError(field: $name, code: 'unknown', message: 'This operation has no such field.'),
                $unknown,
            )), next: $flow);

        $input = $result->run?->state->data;

        return $input instanceof BookInput ? $input : throw InvalidArguments::because($result);
    }

    /** @return list<string> */
    private static function names(): array
    {
        return array_map(static fn(ReflectionParameter $field): string => $field->getName(), new ReflectionMethod(BookInput::class, '__construct')->getParameters());
    }
}
