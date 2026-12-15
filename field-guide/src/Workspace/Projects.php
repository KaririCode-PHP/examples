<?php

declare(strict_types=1);

namespace FieldGuide\Workspace;

use FieldGuide\Arfa\Decision;

interface Projects
{
    public function rename(string $tenant, string $actor, Rename $change): Decision;
}
