<?php

declare(strict_types=1);

function projection(string $class): array
{
    $fields = [];
    foreach ((new ReflectionClass($class))->getProperties(ReflectionProperty::IS_PUBLIC) as $field) {
        if (!$field->isStatic()) {
            $fields[$field->name] = ['type' => match ((string) $field->getType()) {
                'int' => 'integer', 'string' => 'string',
            }];
        }
    }
    return ['type' => 'object', 'properties' => $fields, 'required' => array_keys($fields), 'additionalProperties' => false];
}

function contract(array $routes): array
{
    $input = projection(Quantity::class);
    $input['properties']['quantity'] += ['minimum' => 1, 'maximum' => Quantity::MAX];
    $responses = [200 => ['description' => 'Price in BRL cents', 'content' => [
        'application/json' => ['schema' => projection(Price::class), 'example' => ['totalCentavos' => 2500]],
    ]]];
    foreach (QuoteTransport::ERRORS as $status => $title) {
        $responses[$status] = ['description' => $title, 'content' => ['application/problem+json' => [
            'schema' => ['type' => 'object', 'required' => ['status', 'title'], 'additionalProperties' => false,
                'properties' => ['status' => ['type' => 'integer', 'const' => $status], 'title' => ['type' => 'string']]],
            'example' => ['status' => $status, 'title' => $title],
        ]]];
    }
    $paths = [];
    foreach (array_keys($routes) as $path) {
        $paths[$path] = ['post' => [
            'operationId' => basename($path),
            'x-runtime-rules' => ['JSON integer token only', 'Unit price is determined by the server'],
            'requestBody' => ['required' => true, 'content' => ['application/json' => [
                'schema' => $input, 'example' => ['quantity' => 2],
            ]]],
            'responses' => $responses,
        ]];
    }
    return ['openapi' => '3.1.0', 'info' => ['title' => 'Local quotations', 'version' => '1.0.0'], 'paths' => (object) $paths];
}
