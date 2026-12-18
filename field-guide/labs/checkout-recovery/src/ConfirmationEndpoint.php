<?php

declare(strict_types=1);

namespace KaririCode\Examples\CheckoutRecovery;

use JsonException;

final class ConfirmationEndpoint
{
    /** @return array{int, array<string, mixed>} */
    public static function respond(Checkout $checkout, string $body): array
    {
        $confirmation = self::input($body);
        if ($confirmation === null) {
            return [422, ['error' => 'invalid_confirmation']];
        }

        $decision = $checkout->apply($confirmation);

        // KC-JRN-SPEC-001 D-01: resending a changed intent unchanged never succeeds,
        // so a conflict is 422, not 409, which callers read as "retry later".
        return match ($decision->outcome) {
            Outcome::Accepted => [201, $decision->receipt ?? []],
            Outcome::Replayed => [200, $decision->receipt ?? []],
            Outcome::Conflict => [422, ['error' => 'conflicting_confirmation']],
            Outcome::InvalidOrder => [422, ['error' => 'ineligible_order']],
            Outcome::Retryable => [503, ['error' => 'retry_confirmation']],
        };
    }

    private static function input(string $body): ?Confirmation
    {
        try {
            $input = json_decode($body, true, flags: JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return null;
        }

        if (!is_array($input)
            || !self::validId($input['event_id'] ?? null)
            || !self::validId($input['payment_id'] ?? null)
            || !self::validId($input['order_id'] ?? null)
            || !is_int($input['amount_cents'] ?? null) || $input['amount_cents'] < 1
            || !is_string($input['currency'] ?? null) || preg_match('/\A[A-Z]{3}\z/', $input['currency']) !== 1
        ) {
            return null;
        }

        // event_id identifies delivery, not the business operation.
        return new Confirmation($input['payment_id'], $input['order_id'], $input['amount_cents'], $input['currency']);
    }

    private static function validId(mixed $value): bool
    {
        return is_string($value) && preg_match('/\A[A-Za-z0-9_-]{1,64}\z/', $value) === 1;
    }

}
