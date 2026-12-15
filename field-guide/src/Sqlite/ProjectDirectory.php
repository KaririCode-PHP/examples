<?php

declare(strict_types=1);

namespace FieldGuide\Sqlite;

use FieldGuide\Arfa\Decision;
use FieldGuide\Workspace\{Projects, Rename};

final readonly class ProjectDirectory implements Projects
{
    public function __construct(private Database $db) {}

    public function rename(string $tenant, string $actor, Rename $change): Decision
    {
        $updated = $this->db->query(
            <<<'SQL'
            UPDATE projects SET slug = ?, version = version + 1
            WHERE tenant = ? AND id = ? AND version = ?
              AND EXISTS (
                  SELECT 1 FROM editors WHERE tenant = projects.tenant AND actor = ?
              )
            SQL,
            $change->slug, $tenant, $change->project, $change->version, $actor,
        );
        return $updated->rowCount() === 1
            ? new Decision('renamed', $change->version + 1)
            : new Decision('unchanged');
    }
}
