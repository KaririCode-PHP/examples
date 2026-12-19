<?php

declare(strict_types=1);

namespace App\Auth;

use KaririCode\Authorization\Contract\Policy;
use KaririCode\Authorization\ValueObject\AuthorizationContext;
use KaririCode\Authorization\ValueObject\AuthorizationResult;

/** An editor adds and updates books; only an admin removes them. */
final readonly class BookPolicy implements Policy
{
    private const array ROLE_FOR = [
        'book.add' => 'editor',
        'book.update' => 'editor',
        'book.remove' => 'admin',
    ];

    #[\Override]
    public function evaluate(AuthorizationContext $context): AuthorizationResult
    {
        $role = self::ROLE_FOR[$context->action] ?? null;
        if ($role === null) {
            return AuthorizationResult::abstain(policyName: $this->policyName(), action: $context->action, resourceType: 'book');
        }

        return $context->identity->hasRole($role)
            ? AuthorizationResult::granted(reason: 'The ' . $role . ' role allows ' . $context->action . '.', policyName: $this->policyName(), action: $context->action, resourceType: 'book')
            : AuthorizationResult::denied(reason: $context->action . ' needs the ' . $role . ' role.', policyName: $this->policyName(), action: $context->action, resourceType: 'book');
    }

    #[\Override]
    public function appliesTo(AuthorizationContext $context): bool
    {
        return $context->resource?->type === 'book';
    }

    #[\Override]
    public function policyName(): string
    {
        return 'books';
    }
}
