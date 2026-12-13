<?php

declare(strict_types=1);

use KaririCode\GraphQL\Definition\{Argument, FieldDefinition};
use KaririCode\GraphQL\Enum\OperationType;
use KaririCode\GraphQL\Execution\Executor;
use KaririCode\GraphQL\Language\{Field, Operation, Variable, VariableDefinition};
use KaririCode\GraphQL\Schema\Schema;
use KaririCode\GraphQL\Type\{NonNullType, ObjectType};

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
                resolver: static fn($root, array $args) => quote($auth, $tenant, $args, 'graphql')),
        ]),
        types: [new ObjectType('Price', [new FieldDefinition('totalCentavos', 'Int')])],
    );
    $operation = new Operation(OperationType::Mutation, [
        new Field('quote', ['sku'=>new Variable('sku'), 'quantity'=>new Variable('quantity')], [new Field('totalCentavos')]),
    ], variables: [new VariableDefinition('sku', $sku), new VariableDefinition('quantity', $quantity)]);
    return (new Executor($schema))->execute($operation, variables: $input['variables'])->toResponse();
}
