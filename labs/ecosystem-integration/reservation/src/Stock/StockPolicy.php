<?php

declare(strict_types=1);

namespace App\Stock;

use KaririCode\Authorization\Contract\Policy;
use KaririCode\Authorization\ValueObject\AuthorizationContext;
use KaririCode\Authorization\ValueObject\AuthorizationResult;

/** A clerk reserves. Everyone else, and every other action, is denied. */
final readonly class StockPolicy implements Policy
{
    public const string RESOURCE = 'stock';
    public const string RESERVE = 'stock.reserve';

    #[\Override]
    public function evaluate(AuthorizationContext $context): AuthorizationResult
    {
        return $context->action === self::RESERVE && $context->identity->hasRole('clerk')
            ? AuthorizationResult::granted(reason: 'A clerk reserves.', policyName: $this->policyName(), action: $context->action, resourceType: self::RESOURCE)
            : AuthorizationResult::denied(reason: 'Only a clerk reserves.', policyName: $this->policyName(), action: $context->action, resourceType: self::RESOURCE);
    }

    #[\Override]
    public function appliesTo(AuthorizationContext $context): bool
    {
        return $context->resource?->type === self::RESOURCE;
    }

    #[\Override]
    public function policyName(): string
    {
        return self::RESOURCE;
    }
}
