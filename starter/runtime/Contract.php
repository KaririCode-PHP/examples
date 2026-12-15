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
            foreach ($field->getAttributes(KaririCode\Validator\Attribute\Validate::class) as $attribute) {
                foreach ($attribute->getArguments() as $rule) {
                    if (is_array($rule) && $rule[0] === 'range') {
                        $fields[$field->name] += ['minimum'=>$rule[1]['min'], 'maximum'=>$rule[1]['max']];
                    }
                }
            }
        }
    }
    return ['type' => 'object', 'properties' => $fields, 'required' => array_keys($fields), 'additionalProperties' => false];
}

function contract(array $routes, bool $protected = false): array
{
    $input = projection(Quantity::class);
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
    if ($protected) {
        $responses[401] = ['description' => 'Bearer authentication required', 'headers' => [
            'WWW-Authenticate' => ['schema' => ['type' => 'string']],
        ]];
        $responses[403] = ['description' => 'Tenant or operation forbidden'];
        $responses[429] = ['description' => 'Quota exhausted', 'headers' => [
            'Retry-After' => ['schema' => ['type' => 'integer', 'minimum' => 1]],
        ]];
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
        if ($protected) {
            $paths[$path]['post']['parameters'] = [[
                'name' => 'X-Tenant', 'in' => 'header', 'required' => true, 'schema' => ['type' => 'string'],
            ]];
        }
    }
    $document = ['openapi' => '3.1.0', 'info' => ['title' => 'Local quotations', 'version' => '1.0.0'], 'paths' => (object) $paths];
    if ($protected) {
        $document['components']['securitySchemes']['token'] = ['type' => 'http', 'scheme' => 'bearer'];
        $document['security'] = [['token' => []]];
    }
    return $document;
}
