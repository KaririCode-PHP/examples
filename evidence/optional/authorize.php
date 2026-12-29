<?php

declare(strict_types=1);

require_once __DIR__ . '/../starter/runtime/Access.php';
require_once __DIR__ . '/../transports/QuoteRules.php';

final readonly class MessageQuote
{
    public function __construct(private array $input) {}

    public function handle(): KaririCode\Http\Core\Message\Response
    {
        if (($quote = QuoteRules::decode($this->input)) === null) {
            return new KaririCode\Http\Core\Message\Response(422);
        }
        $price = $quote->price();
        return $price === null ? new KaririCode\Http\Core\Message\Response(404)
            : new KaririCode\Http\Core\Message\Response(200, '', [], \KaririCode\Http\Core\Message\Stream::fromString(json_encode($price, JSON_THROW_ON_ERROR)));
    }
}

function authorizedQuote(string $authorization, string $tenant, array $input): array
{
    // Reload the identity registry on every message so revocation takes effect.
    $access = OrderAccess::configured(new \KaririCode\Http\Core\Factory\HttpFactory(), ['buyer', 'manager']);
    $result = $access->transport($authorization, $tenant, (new MessageQuote($input))->handle(...));
    return $result->getStatusCode() === 200
        ? json_decode((string) $result->getBody(), true, flags: JSON_THROW_ON_ERROR)
        : ['status'=>$result->getStatusCode()];
}
