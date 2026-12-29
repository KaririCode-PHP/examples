<?php

declare(strict_types=1);

use KaririCode\GraphQL\Core\Definition\{Argument, FieldDefinition};
use KaririCode\GraphQL\Enum\OperationType;
use KaririCode\GraphQL\Core\Execution\Executor;
use KaririCode\GraphQL\Core\Language\{Field, Operation, Variable, VariableDefinition};
use KaririCode\GraphQL\Core\Schema\Schema;
use KaririCode\GraphQL\Core\Type\{NonNullType, ObjectType};

final readonly class QuoteResolver
{
    public function __construct(private string $authorization, private string $tenant) {}

    public function resolve(mixed $root, array $args): array
    {
        return quote($this->authorization, $this->tenant, $args, 'graphql');
    }
}

function mutation(array $input, string $auth, string $tenant): array
{
    if (($input['query'] ?? null) !== trim(file_get_contents(__DIR__ . '/quote.graphql'))
        || !is_array($input['variables'] ?? null)) {
        return ['errors'=>[['message'=>'Unknown persisted mutation']]];
    }
    $sku = new NonNullType('String');
    $quantity = new NonNullType('Int');
    $schema = new Schema(
        query: new ObjectType('Query', [new FieldDefinition('health', 'String')]),
        mutation: new ObjectType('Mutation', [
            new FieldDefinition('quote', 'Price', [new Argument('sku', $sku), new Argument('quantity', $quantity)],
                resolver: (new QuoteResolver($auth, $tenant))->resolve(...)),
        ]),
        types: [new ObjectType('Price', [new FieldDefinition('totalCentavos', 'Int')])],
    );
    $operation = new Operation(OperationType::Mutation, [
        new Field('quote', ['sku'=>new Variable('sku'), 'quantity'=>new Variable('quantity')], [new Field('totalCentavos')]),
    ], variables: [new VariableDefinition('sku', $sku), new VariableDefinition('quantity', $quantity)]);
    return (new Executor($schema))->execute($operation, variables: $input['variables'])->toResponse();
}
