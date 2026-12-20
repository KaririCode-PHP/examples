# Examples security diagnostic, 2026-12-20

Exploratory Linux run, **not an owner verdict or ASVS declaration**. The
checkout was `bb95f553d4e4698521101580c1f41c7101adc2cb`. The auth
documentation was then corrected and the six-provider diagnostic repeated for
that app at `5a36cf6635cc4610f4dd177c2ac1bd2627cda5df`.

- PHP 8.4.28, checksum-verified DevKit 1.9.1, Composer 2.11.4 verified against
  the published asset SHA-256, Gitleaks 8.30.1 verified against its published
  checksum, Semgrep 1.188.0 installed using the DevKit hash-pinned Python lock,
  Psalm 6.19.1 from the committed toolchain locks.
- Per-app provisional provider configuration, all six required, severity
  threshold medium. No scanner rule or gate was disabled. No raw scanner
  reports or tool configuration were included here.
- Commands: locked `composer install --no-plugins --no-scripts`,
  `kcode --no-docker init`, `composer test`, `composer security`, and
  separate `composer audit --locked --abandoned=fail --format=json` in
  each app and its DevKit directory. The local admission self-tests passed.

| App | PHPUnit tests / assertions | Semgrep PHP / config | Gitleaks after documented corrections |
| --- | ---: | --- | --- |
| 01-first-app | 9 / 61 | 0 / 0 findings | 0 findings |
| 02-place-order | 13 / 30 | 0 / 0 findings | 0 findings |
| 03-rest-api | 13 / 35 | 0 / 0 findings | 3 generated recipe digests |
| 04-auth | 20 / 57 | 0 / 0 findings | 1 generated recipe digest; down from 4 findings |
| 05-data | 13 / 41 | 0 / 0 findings | 1 generated recipe digest |

The independent Composer application and toolchain reports (ten in total)
contained zero advisories and zero abandoned packages. That does **not**
replace their DevKit provider results: both Composer providers and Psalm
were incomplete in the isolated provider subprocesses on this computer.
All five integrated `composer security` runs remain exit 2. Repeat them
on the trusted runner with native PHP, the documented network access for
Composer, and independently approved inputs.

The auth README now reads the demo keys from the local environment file
instead of copying literal credentials into commands. Its revised loopback
tutorial returned 200, 401, 201, 403 and 204 in order. Gitleaks no longer
reports its README. All five remaining reports are SHA-256 integrity
digests in `kariricode.lock`: four match the generated file and one
matches the installed OpenAPI recipe before the application edits it.
Do not suppress or delete the lockfile. Fix recognition at the DevKit/CLI
boundary, preserve detection of actual credentials there, and then rerun
with the final candidate revision and the reviewed requirement map.

No ASVS level, certification or merge is implied by this diagnostic.
