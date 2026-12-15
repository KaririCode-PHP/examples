<?php

declare(strict_types=1);

use FieldGuide\Flows;
use FieldGuide\Sqlite\{Database, ProjectDirectory};
use FieldGuide\Workspace\RenameProject;

require __DIR__ . '/../bootstrap.php';

$projects = new ProjectDirectory(Database::demo());
$workspace = Flows::workspace(
    rename: new RenameProject($projects, tenant: 'north', actor: 'ana'),
);

$edit = ['project' => 7, 'version' => 1, 'slug' => '  Solar   Lab '];
foreach ([$edit, $edit, ['tenant' => 'south'] + $edit] as $input) {
    $result = $workspace->run($input);
    if ($result->isRejected()) {
        echo "invalid\n";
        continue;
    }
    $change = $result->run->state->data;
    printf("%s version=%s\n", $change->status, $change->value ?? '-');
}
