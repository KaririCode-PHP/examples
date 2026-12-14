<?php

declare(strict_types=1);

require_once __DIR__ . '/../starter/runtime/Access.php';
require_once __DIR__ . '/../transports/QuoteRules.php';

function authorizedQuote(string $authorization, string $tenant, array $input): array
{
    // Reload the identity registry on every message so revocation takes effect.
    $access = OrderAccess::configured(['buyer', 'manager']);
    $result = $access->transport($authorization, $tenant, static function () use ($input) {
        if (!QuoteRules::valid($input)) {
            return new KaririCode\Http\Message\Response(422);
        }
        $price = QuoteRules::price($input);
        return $price === null ? new KaririCode\Http\Message\Response(404)
            : new KaririCode\Http\Message\Response(200, '', [], \KaririCode\Http\Message\Stream::fromString(json_encode($price, JSON_THROW_ON_ERROR)));
    });
    return $result->getStatusCode() === 200
        ? json_decode((string) $result->getBody(), true, flags: JSON_THROW_ON_ERROR)
        : ['status'=>$result->getStatusCode()];
}
