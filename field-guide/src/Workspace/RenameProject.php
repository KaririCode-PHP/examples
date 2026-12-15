<?php

declare(strict_types=1);

namespace FieldGuide\Workspace;

use FieldGuide\Arfa\Decision;

final readonly class RenameProject
{
    public function __construct(
        private Projects $projects,
        private string $tenant,
        private string $actor,
    ) {}

    public function handle(Rename $change): Decision
    {
        return $this->projects->rename($this->tenant, $this->actor, $change);
    }
}
