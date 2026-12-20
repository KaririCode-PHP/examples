<?php

declare(strict_types=1);

namespace App\Auth;

use KaririCode\Authenticator\Contract\Authenticator;
use KaririCode\Authenticator\Core\Result\AuthenticationResult;
use KaririCode\Authenticator\Enum\FailureReason;
use KaririCode\Observability\Contract\Logger;

/** Audits attempted authentication without collecting credentials or diagnostic text. */
final readonly class AuditedAuthenticator implements Authenticator
{
    public function __construct(private Authenticator $inner, private Logger $logger) {}

    #[\Override]
    public function authenticate(mixed $source): AuthenticationResult
    {
        $result = $this->inner->authenticate($source);
        if ($result->reason === FailureReason::MissingCredential) {
            // Reads may be anonymous. The authorizer audits protected writes
            // attempted without credentials.
            return $result;
        }

        if ($result->authenticated) {
            $this->logger->info('Authentication succeeded', [
                'event.type' => 'authn.succeeded',
                'authn.scheme' => $result->scheme?->name,
            ]);
        } else {
            $this->logger->warning('Authentication failed', [
                'event.type' => 'authn.failed',
                'authn.scheme' => $result->scheme?->name,
                'authn.reason' => $result->reason?->name,
            ]);
        }

        return $result;
    }
}
