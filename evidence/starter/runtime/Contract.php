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

/** Sort object keys only. Lists, JSON types, and endpoint policy remain observable. */
function stableContract(mixed $value): mixed
{
    if ($value instanceof stdClass) {
        $entries = get_object_vars($value);
        ksort($entries, SORT_STRING);
        return (object) array_map(stableContract(...), $entries);
    }

    return is_array($value) ? array_map(stableContract(...), $value) : $value;
}

/** @return array{ok: bool, policy: string, checked: int, differences: list<string>} */
function checkContract(array $current): array
{
    $path = __DIR__ . '/quotation-v1.json';
    if (!is_file($path) || is_link($path) || ($bytes = file_get_contents($path, false, null, 0, 262145)) === false
        || strlen($bytes) > 262144) {
        throw new StarterIssue('No local quote baseline. Generate the starter with --profile=quote.');
    }
    $baseline = json_decode($bytes, false, 64, JSON_THROW_ON_ERROR);
    if (!(($baseline->paths ?? null) instanceof stdClass) || get_object_vars($baseline->paths) === []) {
        throw new StarterIssue('The baseline must describe at least one existing route.');
    }

    $document = json_decode(json_encode($current, JSON_THROW_ON_ERROR), false, 64, JSON_THROW_ON_ERROR);
    $equal = static fn(mixed $left, mixed $right): bool => json_encode(stableContract($left), JSON_THROW_ON_ERROR)
        === json_encode(stableContract($right), JSON_THROW_ON_ERROR);
    $differences = [];
    foreach ($baseline->paths as $route => $expected) {
        if (!$expected instanceof stdClass || get_object_vars($expected) === []) {
            throw new StarterIssue('The baseline contains an empty or invalid route.');
        }
        if (!$equal($document->paths->{$route} ?? null, $expected)) {
            $differences[] = 'paths:' . $route;
        }
    }
    foreach (['openapi', 'security', 'components'] as $section) {
        if (!$equal($document->{$section} ?? null, $baseline->{$section} ?? null)) {
            $differences[] = $section;
        }
    }

    return ['ok' => $differences === [], 'policy' => 'existing-routes-exact',
        'checked' => count(get_object_vars($baseline->paths)), 'differences' => $differences];
}
