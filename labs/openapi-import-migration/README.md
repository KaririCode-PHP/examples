# An OpenAPI upgrade moved two classes. What should a codemod touch?

A small export command produces a Books API document. After moving from OpenAPI 1.0.1 to 3.2.0 it stops loading two classes. The public names moved under `Core` in 2.0.0, as documented in [its changelog](https://github.com/KaririCode-PHP/openapi/blob/43e84a3d545ba1d4214ad2a977df10b42e568937/CHANGELOG.md#200--2026-12-17). The export is still supposed to produce the same document.

## Run the before/after experiment

Use a POSIX environment, PHP 8.4+ and Composer 2. From this directory:

```sh
composer install --working-dir=legacy --no-interaction --no-plugins --no-scripts
composer install --no-interaction --no-plugins --no-scripts
composer test
```

The two dependency locks install side by side but run in **separate PHP processes**, so classes from one release cannot contaminate the other. The verifier checks that the original fails on 3.2.0, that the migrated fixture works on 3.2.0, and that its output is byte-identical to the original fixture on 1.0.1. It tests a metadata-only document, not every OpenAPI feature or the old project's entire export command.

OpenAPI 1.0.1 and its router ask for `kariricode/exception` 2, whose support ends. The alias `3.0.1 as 2.2.2` in [legacy/composer.json](legacy/composer.json) installs version 3 in its place. The exception families that both packages extend did not change, so this is enough for a control that runs one fixture. An application should update the library instead.

## Decide before applying a patch

Open [the original fixture](fixtures/before.php) and predict which references should change. A literal replacement also changes a comment, a user-facing string and an unrelated import that contains the old text. A visitor over the **KaririCode Parser** tree selects only the class import and the fully qualified constructor. The application edits the matching name tokens at their byte offsets instead of pretty-printing the whole file. The alias and named arguments stay unchanged.

| Input | Proposed behavior |
| --- | --- |
| Exact class import and fully qualified constructor in the supported fixture | Two token edits; the second pass is a no-op |
| Historical text and another package with a matching suffix | Do not change |
| Grouped import or dynamic variable constructor | Report that the whole file needs review; do not apply the other edits |
| Parse error | Do not plan edits |

This is a deliberately narrow lab, not a general migration command. It covers **two** OpenAPI names, a simple import, and a fully qualified `new` expression. It does not infer user-defined aliases via runtime strings, migrate all annotation and type positions, or certify arbitrary projects. In a real application, add compile and route-contract tests before automating more call shapes. The proposed edit plan does not write source files; the test runs only checked fixtures and a verified temporary copy.
