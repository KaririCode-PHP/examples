<?php

declare(strict_types=1);

/** Inspect the isolated 04-auth HTTP server's audit log without echoing its records. */
function assertAudit(bool $valid, string $failure): void
{
    if (!$valid) {
        throw new RuntimeException($failure);
    }
}

/** @return array{by_trace: array<string, list<array<string,mixed>>>, count: int} */
function readAudit(string $path): array
{
    $lines = file($path, FILE_IGNORE_NEW_LINES);
    if ($lines === false) {
        throw new RuntimeException('Missing isolated HTTP server log.');
    }
    $byTrace = [];
    $count = 0;
    foreach ($lines as $line) {
        foreach (['editor-demo-key', 'admin-demo-key', 'invalid-audit-fixture-key', 'audit-private-fixture'] as $private) {
            assertAudit(!str_contains($line, $private), 'A credential or request field was copied into the server log.');
        }
        if (!str_starts_with($line, '{')) {
            continue;
        }
        $event = json_decode($line, true, flags: JSON_THROW_ON_ERROR);
        if (!is_array($event) || ($event['channel'] ?? null) !== 'security') {
            continue;
        }
        $trace = $event['trace.id'] ?? null;
        $span = $event['span.id'] ?? null;
        if (!is_string($trace) || !is_string($span) || preg_match('/\A[0-9a-f]{32}\z/', $trace) !== 1 || preg_match('/\A[0-9a-f]{16}\z/', $span) !== 1) {
            throw new RuntimeException('A security event has no usable trace/span link.');
        }
        $byTrace[$trace][] = $event;
        ++$count;
    }

    return ['by_trace' => $byTrace, 'count' => $count];
}

function decision(array $event): string
{
    $context = $event['context'] ?? null;
    if (!is_array($context)) {
        throw new RuntimeException('A security event has no structured context.');
    }
    $type = $context['event.type'] ?? null;

    return match ($type) {
        'authn.failed' => ($context['authn.reason'] ?? '') === 'InvalidApiKey' ? 'invalid-key' : 'other-authentication-failure',
        'authn.succeeded' => ($context['authn.scheme'] ?? '') === 'ApiKey' ? 'valid-key' : 'other-authentication-success',
        'authz.decision' => match ([$context['authz.action'] ?? '', $context['authz.decision'] ?? '', $context['actor.anonymous'] ?? null]) {
            ['book.add', 'Denied', true] => 'anonymous-add-denied',
            ['book.add', 'Granted', false] => 'editor-add-granted',
            ['book.remove', 'Denied', false] => 'editor-remove-denied',
            ['book.remove', 'Granted', false] => 'admin-remove-granted',
            default => 'other-decision',
        },
        default => 'other-event',
    };
}

try {
    assertAudit($argc === 2, 'Usage: auth-audit.php HTTP_SERVER_LOG');
    $data = readAudit($argv[1]);
    $groups = [];
    foreach ($data['by_trace'] as $events) {
        assertAudit(count(array_unique(array_column($events, 'span.id'))) === 1, 'One request used different audit span IDs.');
        $groups[] = implode(',', array_map(decision(...), $events));
    }
    sort($groups);
    $expected = [
        'anonymous-add-denied',
        'invalid-key',
        'valid-key,admin-remove-granted',
        'valid-key,editor-add-granted',
        'valid-key,editor-remove-denied',
    ];
    sort($expected);
    assertAudit($groups === $expected && $data['count'] === 8, 'Expected five separate request audit groups and eight security events.');
    echo json_encode(['requests' => count($groups), 'security_events' => $data['count'], 'credential_or_payload_present' => false], JSON_THROW_ON_ERROR) . "\n";
} catch (Throwable $failure) {
    fwrite(STDERR, $failure->getMessage() . "\n");
    exit(2);
}
