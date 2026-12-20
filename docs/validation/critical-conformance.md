# Critical conformance: scope and required evidence

This gate extends the combined validation branch. It does not claim full component certification. Its separation of executable controls and declarations follows [KaririCode Specification V4.8.1 §§24, 29.1–29.3](https://github.com/KaririCode-PHP/specification/blob/9bc7283cf790daaca9ca8dd5e8e8b0533e8e42f3/spec/06-Process-and-Governance.md) and preserves the [Journal's separate admission criteria](https://github.com/KaririCode-PHP/documentation/blob/679d8b4834cf554d5658ad518c8b20f716eee64a/docs/journal/KC-JRN-SPEC-001.md).

## What blocks the critical gate

| Requirement | Scope and evidence | Failure policy |
| --- | --- | --- |
| PHP syntax and frozen CLI | Every tracked PHP file in the five generated apps and the two lab paths; their known bin/console entry points and the catalog HTTP probe. The regeneration job keeps the exact CLI candidate. | Any lint error blocks. The existing regeneration and DevKit quality gates remain separate and mandatory for the five apps. |
| Dependency integrity and known advisories | Every tracked Composer lock in this scope, including the two isolated OpenAPI runtimes and the historical checkout comparator locks. Composer validates lock freshness and audits with abandoned packages treated as failures. | Any schema, stale lock, abandoned dependency, blocking advisory or unavailable provider blocks. The two historical comparator manifests intentionally pin exact versions: only constraint advice is disabled there, not lock validation or audit. |
| Credential patterns | Pinned DevKit 1.9.1 PHAR, verified by SHA-256, scans the checkout after passing its self-test. | Failure blocks. Secret-finding output is not uploaded in the evidence artifact. |
| SBOM | DevKit emits one CycloneDX document for each tracked dependency scope, checked for expected format and an inventory. | Missing, malformed or failed output blocks. This is evidence for the candidate, not release provenance or a toolchain SBOM. |
| Quality and failure controls | Existing DevKit quality on the five generated apps and independent PHPUnit/fixture verifiers from their original workflows. See [consolidation](journal-consolidation-2026-12-19.md) for exact source heads. | Every applicable CI workflow still has to pass. Tests for synthetic network, time, replica or carrier behavior are not qualification of a production topology. |

Run the critical evidence step on PHP 8.4 or 8.5 with the pinned DevKit and Composer available. The evidence directory must be empty and outside the checkout:

```sh
bash tools/critical-conformance.sh /absolute/path/to/kcode.phar /absolute/path/to/evidence
```

The workflow archives the revision, runtime versions, dependency reports, SBOMs, and each project's official `spec:check` JSON. Do not interpret “critical safety and Spec evidence” as “Spec certification.” The `spec_check` column records the actual `spec:check` exit; `asvs_automated` records the separate `composer security` exit for applications. The official Spec JSON identifies missing declarations or configuration. The [scope catalog](conformance-scopes.json) must match every audited Composer lock, and `scope-admission.json` records the result by scope. A missing, duplicate or contradictory result fails admission. Schema 2 joins the command exits and official Spec report against the full scope catalog. It distinguishes declaration failures from security failures (exit 1) and incomplete security evidence (exit 2 or an unexpected exit). A valid declaration does not compensate for an incomplete or failed automated security gate. Supply-chain requirements also apply to non-application scopes. The thirteen non-application diagnostics remain visible and never substitute for their functional or safety checks. A completed diagnostic may report missing application configuration without blocking that teaching scope. An incomplete diagnostic, unexpected exit, or inconsistent exit and check statuses blocks the critical gate; malformed or duplicate checks are rejected outright. See the [application assurance review](application-assurance.md) for evidence and open controls. Even when local checks pass, the report keeps release certification as `not-established`: the separate owner evidence and requirement review have not been authenticated by this collector.

## Certification blockers, not exceptions

All five application scaffolds now commit a DevKit lock, strict PHPUnit
settings, PHPStan max, Psalm level 1 and PER Coding Style configuration.
The generation workflow compares the files with a clean CLI regeneration,
checks that DevKit uses the committed lock, audits it and requires results
from all four tools. It pins an unreleased CLI commit for validation.

App metadata still does not declare ARFA or ASVS levels. The other
thirteen Composer scopes (standalone labs, the legacy OpenAPI fixture
and checkout comparators included) have not inherited the application
toolchain. Keep their diagnostic results visible and determine
applicability before assigning a component-level requirement. Adding
badges or empty declarations cannot establish a conformance claim.

- For distributable components, run the full §29.1 matrix with a pinned toolchain lock, PHPStan max, Psalm 1, no baseline, style, complexity, tests and mutation; add §24 provider evidence, threat coverage and manual G3. A declarative `spec:check` is not a test runner.
- For educational fixtures, do not claim a component error-code range, an ASVS level, broker/replica qualification, or production readiness merely because a fixture is executable. A full analyser pass for their application code is a separate requirement that is not discharged by lint. No suppression or threshold now substitutes for it.
- For the portal, no unadmitted lab is marked published or editor-reviewed. The documentation prebuild proves manifests, bilingual admission and source evidence for journeys that are actually admitted.
- Keep release/tag/deploy closed until the agreed gates and manual reviews are complete. Queue's independent changes are not in this scope.

**Threat boundaries checked in the current example suite:** only local synthetic fixtures; installed dependencies are locked and inventoried; the framework's authentication example rejects unauthorized writes; partial export fixtures never become the final file; the refund trace fixture records bounded synthetic metadata and contains no provider credentials. These do not amount to an ASVS audit of an application exposed to real users.
