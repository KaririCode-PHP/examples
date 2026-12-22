<?php

declare(strict_types=1);

namespace BooksLab\Mcp;

use KaririCode\Authorization\Contract\Policy;
use KaririCode\Authorization\ValueObject\AuthorizationContext;
use KaririCode\Authorization\ValueObject\AuthorizationResult;

/**
 * Whoever is authenticated reads the shelf of its own tenant, as GET /books
 * does over HTTP. The BookPolicy of 04-auth decides nothing about reading, and
 * a tool that no policy grants is denied.
 */
final readonly class ShelfPolicy implements Policy
{
    public const string RESOURCE = 'shelf';

    public const string READ = 'shelf.read';

    #[\Override]
    public function evaluate(AuthorizationContext $context): AuthorizationResult
    {
        return $context->action === self::READ && !$context->identity->isAnonymous()
            ? AuthorizationResult::granted(reason: 'A caller reads the shelf of its tenant.', policyName: $this->policyName(), action: $context->action, resourceType: self::RESOURCE)
            : AuthorizationResult::denied(reason: 'Only an authenticated caller reads a shelf.', policyName: $this->policyName(), action: $context->action, resourceType: self::RESOURCE);
    }

    #[\Override]
    public function appliesTo(AuthorizationContext $context): bool
    {
        return $context->resource?->type === self::RESOURCE;
    }

    #[\Override]
    public function policyName(): string
    {
        return 'shelf';
    }
}
