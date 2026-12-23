<?php

declare(strict_types=1);

namespace App\Auth;

use KaririCode\Authorization\Core\Policy\AbstractPolicy;
use KaririCode\Authorization\ValueObject\AuthorizationContext;
use KaririCode\Authorization\ValueObject\AuthorizationResult;

/** An editor adds and updates books; only an admin removes them. */
final class BookPolicy extends AbstractPolicy
{
    #[\Override]
    public function policyName(): string
    {
        return 'books';
    }

    #[\Override]
    public function appliesTo(AuthorizationContext $context): bool
    {
        return $context->resource?->type === 'book';
    }

    #[\Override]
    protected function evaluateAction(AuthorizationContext $context): AuthorizationResult
    {
        $role = match ($context->action) {
            'books.add', 'books.update' => 'editor',
            'books.remove' => 'admin',
            default => null,
        };

        return $role !== null && $context->identity->hasRole($role)
            ? $this->granted("The {$role} role allows it.", $context)
            : $this->denied('No role of the caller allows it.', $context);
    }
}
