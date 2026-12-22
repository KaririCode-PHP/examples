<?php

declare(strict_types=1);

namespace BooksLab\Tests\Support;

/** The messages of a client of MCP 2026-07-28, and what it reads in an answer. */
final readonly class McpCall
{
    public static function of(string $tool, string $arguments, ?string $key = null): string
    {
        return self::message('tools/call', ['name' => $tool, 'arguments' => json_decode($arguments, false, 8, JSON_THROW_ON_ERROR)], $key);
    }

    /** @param array<string, mixed> $params */
    public static function message(string $method, array $params = [], ?string $key = null): string
    {
        $extension = $key === null ? [] : ['extensions' => ['org.kariricode/idempotency' => new \stdClass()]];
        $meta = [
            'io.modelcontextprotocol/protocolVersion' => '2026-07-28',
            'io.modelcontextprotocol/clientCapabilities' => (object) $extension,
            ...($key === null ? [] : ['org.kariricode/idempotencyKey' => $key]),
        ];

        return json_encode(['jsonrpc' => '2.0', 'id' => 1, 'method' => $method, 'params' => [...$params, '_meta' => $meta]], JSON_THROW_ON_ERROR);
    }

    /** What is at the path of an answer, or null. */
    public static function read(string $answer, string|int ...$path): mixed
    {
        $value = json_decode($answer, true, 32, JSON_THROW_ON_ERROR);

        foreach ($path as $name) {
            $value = is_array($value) ? $value[$name] ?? null : null;
        }

        return $value;
    }
}
