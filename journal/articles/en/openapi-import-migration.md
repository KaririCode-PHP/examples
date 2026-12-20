## An OpenAPI upgrade moved two classes

A small export command produces a Books API document. After moving from KaririCode OpenAPI 1.0.1 to 2.0.0, it stops loading two classes: their names moved under `Core`, as the [2.0.0 changelog](https://github.com/KaririCode-PHP/openapi/blob/43e84a3d545ba1d4214ad2a977df10b42e568937/CHANGELOG.md#200--2026-12-17) documents. The rule: migrate the code so that the export produces exactly the same document, without touching text that only mentions the old names.

## Replace the text, or edit the syntax tree?

Open [the original fixture](https://github.com/KaririCode-PHP/examples/blob/e7f156467984a424734acd1b736961e244a89fbc/labs/openapi-import-migration/fixtures/before.php) and predict which references should change. A literal search-and-replace is the fastest migration, and for these two names it would make the code load. It would also rewrite a comment, a user-facing string and an import from another package whose name ends with `KaririCode\OpenApi\Model\Info`. The lab does not run that replacement as a control; the fixture shows each match.

## Run the before and after

Use a POSIX shell, PHP 8.4+, Composer 2, curl and tar. Two dependency locks install side by side and run in separate PHP processes, so classes from one release cannot leak into the other.

```sh
(
  set -eu
  revision=e7f156467984a424734acd1b736961e244a89fbc
  work=$(mktemp -d)
  curl -fL "https://codeload.github.com/KaririCode-PHP/examples/tar.gz/$revision" -o "$work/examples.tar.gz"
  mkdir "$work/examples"
  tar -xzf "$work/examples.tar.gz" -C "$work/examples" --strip-components=1
  cd "$work/examples/labs/openapi-import-migration"
  composer install --working-dir=legacy --no-interaction --no-plugins --no-scripts
  composer install --no-interaction --no-plugins --no-scripts
  composer test
)
```

The verifier checks that the original fails on 2.0.0, that the migrated fixture works on 2.0.0, and that its output is byte-identical to the original on 1.0.1. Compare the result with the [sample run](https://github.com/KaririCode-PHP/examples/blob/e7f156467984a424734acd1b736961e244a89fbc/labs/openapi-import-migration/observations-sample.jsonl) and the [expected fixture](https://github.com/KaririCode-PHP/examples/blob/e7f156467984a424734acd1b736961e244a89fbc/labs/openapi-import-migration/fixtures/expected.php):

| Input | Behavior of the plan |
| --- | --- |
| Exact class import and fully qualified constructor | Two token edits; the second pass is a no-op |
| Historical text and another package with a matching suffix | No change |
| Grouped import or dynamic constructor | Review the whole file; no other edit is applied |
| Parse error | No edits planned |

The [CI workflow](https://github.com/KaririCode-PHP/examples/blob/e7f156467984a424734acd1b736961e244a89fbc/.github/workflows/openapi-import-migration.yml) runs the same entry point.

## Where the visitor chooses

The [migration plan](https://github.com/KaririCode-PHP/examples/blob/e7f156467984a424734acd1b736961e244a89fbc/labs/openapi-import-migration/OpenApiImportMigration.php) changes an import only when it is a class import with an exact moved name:

```php
if ($node instanceof UseNode && $node->type() === 'class' && $this->review === []) {
    $mapped = $this->moved($node->name());
    if ($mapped !== null) {
        $this->capture($node, $node->name(), $mapped);
    }
}
```

The [same class](https://github.com/KaririCode-PHP/examples/blob/e7f156467984a424734acd1b736961e244a89fbc/labs/openapi-import-migration/OpenApiImportMigration.php) then replaces only the matching tokens, from the end of the file backwards, so earlier offsets stay valid:

```php
krsort($visitor->edits);
foreach ($visitor->edits as $offset => $edit) {
    $output = substr_replace($output, $edit['new'], $offset, strlen($edit['old']));
}
```

KaririCode Parser builds the tree and the source spans; the application decides which nodes are targets. Editing tokens in place keeps the alias, the comment and the named arguments, instead of pretty-printing the whole file. A grouped import or `new $class` stops the plan and asks for review.

## Decide what the codemod may touch

The plan made two token edits, the second pass made none, the grouped and dynamic shapes were sent to review, and the migrated export was byte-identical to the original document. If an upgrade only moves names, target the import and qualified-name tokens through the syntax tree, edit them in place, and send any shape the plan does not recognize to a person. The lab covers two names, a simple import and a fully qualified `new`; it does not infer aliases built from runtime strings, migrate annotation and type positions, or certify arbitrary projects, and the plan writes no source files. In a real application, add compile and route-contract tests before automating more call shapes.

The next release moves a class that your code also builds from a string at runtime. Would the visitor see it? Decide which signal should send that file to review.
