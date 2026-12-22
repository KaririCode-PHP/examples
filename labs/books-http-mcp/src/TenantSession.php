<?php

declare(strict_types=1);

namespace BooksLab;

use KaririCode\ORM\Contract\Session;

/**
 * The ORM session of one call. A server over stdio, and an HTTP worker, live
 * longer than a call: each call starts without what the last one read, and
 * with its own tenant. The ORM refuses a session that changes tenant halfway.
 */
final readonly class TenantSession
{
    public function __construct(private Session $session) {}

    public function for(Caller $caller): Session
    {
        $this->session->resetForRequest();
        $this->session->setTenant($caller->tenant->value);

        return $this->session;
    }
}
