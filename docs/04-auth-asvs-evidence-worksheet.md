# 04-auth: ASVS 5.0 evidence worksheet

Status: **draft, partial, not an attestation**. This worksheet is for owner
review, not a policy input. The selected level, deployment scope, signed-off
applicability and final verdict are all open.

Inspected candidate: [`7987b6b`](https://github.com/KaririCode-PHP/examples/tree/7987b6bedb8faa500c1c63016c6799506d80189b/04-auth).
Standard: [OWASP ASVS 5.0.0](https://github.com/OWASP/ASVS/releases/tag/v5.0.0).
Runner instructions: [owner review](security-evidence-owner-review.md).

## Intended behavior and existing evidence

The tutorial describes public book reads, editor and admin writes, and admin-only
deletion. The reviewed boundary is the generated HTTP application; controls for
a deployed TLS endpoint, secrets and log storage are not inferred from localhost.

| Requirement or control | Inspected evidence | Review still required |
| --- | --- | --- |
| ASVS 5.0.0 8.2.1, function-level permissions | [README](../04-auth/README.md) describes public reads and role-restricted book operations. [BookPolicyTest](../04-auth/tests/Auth/BookPolicyTest.php) and the HTTP smoke workflow are evidence candidates. | Reconcile every registered route and method with the approved access matrix, including routes outside the books tutorial. Record exact runner evidence. |
| ASVS 5.0.0 8.3.1, server-side authorization | [HTTP wiring](../04-auth/config/http.php), [auth package registration](../04-auth/config/packages/auth.php) and [failure tests](../04-auth/tests/Auth/FailClosedHttpTest.php) are evidence candidates; the failure tests assert that a credential or policy backend failure does not reach the write handler. | Prove the generated deployment uses the same middleware order and route policy. Do not infer whole-app coverage from two injected failure cases. |
| ASVS 5.0.0 8.2.2, data-specific access | The documented book policy is role-based over a shared catalog. | Decide whether any books, subscriptions or fields have owner or tenant boundaries. If so, test distinct principals and justify any non-applicability against the actual data model. |
| Error handling and audit data | [SecurityBoundaryTest](../04-auth/tests/SecurityBoundaryTest.php) covers the generic error response; [AuditedAuthenticator](../04-auth/src/Auth/AuditedAuthenticator.php) is the audit implementation. | Verify forbidden data is absent from emitted records on the deployed sink, and record event redaction, correlation, access and retention separately. |
| Deployment controls | Local demo keys and loopback HTTP are tutorial fixtures. | Record production credential provisioning, rotation and revocation, TLS and trusted proxy configuration, and the applicable log controls. Do not declare them passed based on the demo. |

## Route coverage on the inspected candidate

The policy applies to book mutations, not to every POST. Review each edge
against its intended access before assigning a verdict. The HTTP smoke tests
exercise the real kernel and container; the injected-failure tests have a
narrower purpose and do not replace that route-level evidence.

| Route | Observed design | Evidence or gap |
| --- | --- | --- |
| `GET /health` | Public health response | The Framework examples workflow checks the expected body. |
| `GET /books` | Public list | The same workflow checks anonymous HTTP 200. |
| `GET /books/{id}` | Public read by ID | The [route integration](../04-auth/tests/Auth/FailClosedHttpTest.php) checks anonymous 200 for a stored book and 404 for an unknown ID. |
| `POST /books` | Editor or admin | Live CI checks no key and invalid key (401) and editor (201); record a separate admin assertion. |
| `PATCH /books/{id}` | The editor role; the configured admin also has it | [FailClosedHttpTest](../04-auth/tests/Auth/FailClosedHttpTest.php) runs the registered routes, real authentication, BookPolicy, validation, resource and file store. Anonymous: 401. Authenticated reader fixture: 403. Both denials preserve the file digest and stored record and do not echo the edited title or reader key. Editor: 200 and updated title persisted, with price unchanged. Separate fault-injection cases check that credential or policy exceptions never reach the write handler. |
| `DELETE /books/{id}` | Admin only | Live CI checks editor denial (403) and admin success (204). |
| `POST /subscriptions` | Public validation demo; not a persisted subscription | The [README](../04-auth/README.md) now describes the public validation boundary and [ApplicationTest](../04-auth/tests/ApplicationTest.php) verifies the normalized response. The flow binds no persistence or sender. If any side effect is added, review abuse controls and privacy before carrying this rationale forward. |

The [HTTP smoke workflow](../.github/workflows/framework-examples.yml) also
checks the local server log for expected security events without fixture
credentials or request fields, and verifies that the checker rejects a
synthetic unsafe log entry. This does not prove that a production log sink
is configured safely.

## Current disposition

The [Framework examples run](https://github.com/KaririCode-PHP/examples/actions/runs/50615574436) passed on all six lanes, including auth on PHP 8.4.29 and 8.5.14 (four fail-closed tests and 38 assertions in each auth job). [Critical admission](https://github.com/KaririCode-PHP/examples/actions/runs/50615574502) failed on both versions. For `04-auth`, manifest validation, dependency
audit, and SBOM generation returned 0; official `spec:check` returned 1 and
automated security evidence was incomplete (2). See the
[exploratory six-provider run](validation/examples-asvs-diagnostic-2026-12-20.md)
for separately observed provider gaps. Neither the smoke test nor a successful
scanner run establishes an ASVS level.

The next owner-reviewed run must bind the policy digests, provider verdicts and
applicability decisions to the final candidate. Leave unverified controls open;
do not add an ASVS declaration or merge on these results.

## Closure evidence for the inspected revision

Baseline: [`f2123ae`](https://github.com/KaririCode-PHP/examples/commit/f2123aef9da46050099739c8635a2e80ac4621c3).
Candidate: [`7987b6b`](https://github.com/KaririCode-PHP/examples/commit/7987b6bedb8faa500c1c63016c6799506d80189b),
incorporating the current main at `5eafcfb`. The authentication defect was
missing verification at the HTTP and persistence boundary, not an observed
authorization bypass. The production PHP code and dependency locks are unchanged.

| Measure | Baseline | Candidate | Scope and evidence |
| --- | --- | --- | --- |
| PHPUnit | 20 tests / 57 assertions | 21 / 80 | Local PHP 8.4.28, `04-auth`; candidate all five apps: 69 / 247 |
| Fail-closed tests | 3 / 15 | 4 / 38 | Pinned DevKit PHPUnit 11.5.56; both auth CI jobs |
| Local line coverage | 89.88% (231/257) | 93.77% (241/257) | `04-auth/src`, same environment, PHPUnit 11.5.58 with PCOV; diagnostic, not release attestation |
| Static analysis and style | Green on PHP 8.4 CI | Green on both auth CI jobs | Pinned DevKit `quality`: PHPStan max, Psalm 1, PHP-CS-Fixer and PHPUnit |
| Complexity | Production source unchanged | 60 methods within budget, zero accepted breaches | DevKit `complexity`, `04-auth` |
| Performance | Production source unchanged | No findings in 21 source files; one instruction lane passed; no attributable HTTP speed change | DevKit `perf:audit`, `perf:cachegrind` and paired loopback benchmark, detailed below |
| Mutations | 46.59% MSI / 53.21% covered MSI | 51.81% MSI / 56.58% covered MSI; failed | Infection 0.35.10 on PHP 8.4.28, all `04-auth/src`, minimum 80% on both; details below |
| Architecture and dependencies | Existing architecture | No new production lines, classes, interfaces or dependencies | Three changed files relative to both parents' combined content: test, README and CI matrix |
| Manifest, dependency audit and SBOM | 18/18 passed for each PHP | 18/18 passed for each PHP | `results.tsv` in both critical-admission artifacts; includes five apps, ten labs, two comparators and one legacy fixture |
| Spec and ASVS | Blocked | Blocked | `spec:check` exit 1 in all 18 scopes. ASVS exit 2 in five applications; other scopes are not app assessments or declared conformant. |
| CI PHP 8.4 / 8.5 | Critical admission red / red | Critical admission red / red | Separate from both green auth behavior and quality lanes |

The local live server also returned 201 for fixture creation, 401 for an
anonymous edit without changing the persisted file, and 200 for the editor
with the new value on disk. The read-only credential exists only in the
test: no new role configuration or production route was added.

**NO-GO.** Mutation remains below the required floor. Run the six official providers on the approved isolated runner
and review application applicability, including deployment controls, for the
final source revision. The public check cannot infer approval from an
out-of-band run: the owner must establish how the required check receives a
reviewed, revision-bound result without exposing private inputs. No ASVS
level, approval, release, or merge is implied.

## Follow-up: mutation and measured performance

Compared [`f2123ae`](https://github.com/KaririCode-PHP/examples/commit/f2123aef9da46050099739c8635a2e80ac4621c3)
with [`6a00cae`](https://github.com/KaririCode-PHP/examples/commit/6a00caed7b93cfa0e80df11e52e5c7a05944afac)
on the same shared Linux x86-64 host, AMD EPYC 9V74, PHP 8.4.28.
Application source, runtime configuration, public entry point and Composer
lock were identical. These follow-up measurements are local to PHP 8.4;
they are not executions on PHP 8.5 or additions to the CI workflow.

### Mutation gate: failed in both revisions

Infection 0.35.10, PHPUnit 11.5.58 and PCOV ran via pinned DevKit 1.9.1 with
`kcode --no-docker run infection --threads=1 --with-uncovered`, on the full
`04-auth/src` tree, with `minMsi` and `minCoveredMsi` both set to 80 as in
[Specification 4.8.1 §19.4](https://github.com/KaririCode-PHP/specification/blob/v4.8.1/spec/03-Code-Standardization.md#194-mutation-testing).
Infection was installed to an isolated QA toolchain; no app dependency or
repository lock was changed for the assessment.

| Revision | Generated | Killed | Survived | Uncovered | MSI | Covered MSI | Exit |
| --- | ---: | ---: | ---: | ---: | ---: | ---: | ---: |
| A | 249 | 116 | 102 | 31 | 46.59% | 53.21% | 1 |
| B | 249 | 129 | 99 | 21 | 51.81% | 56.58% | 1 |

Zero errors, syntax errors, timeouts, skipped or ignored mutants in either
arm. No equivalent-mutant classification was claimed. Prioritize missing
behavior assertions and review equivalence rather than narrowing the source
or reducing either threshold.

### Performance: no speed claim

The DevKit `perf:cachegrind` steady-pass lane exercised a real catalog read
with an immutable seed, Valgrind 3.24.0 and OPcache. Baseline **527,541**
instructions, candidate **527,422** (−0.023%), baseline repeat **527,314**.
The candidate was inside the 1% limit and inside the observed baseline
variation. This was a temporary measured lane, not a committed performance
baseline or an approval for other routes and runtimes.

The ordinary HTTP workload used one serial loopback client, the PHP
development server, OPcache/JIT off and tmpfs-backed BookStore. Each route had
12 alternating AB/BA pairs, 30 discarded warm-up requests and 250 measured
requests per arm in each pair. All **12,000 measured requests** returned
valid HTTP 200 responses; GET representations matched and every PATCH arm
ended with the expected persisted catalog.

| Route | p50 A → B (ms) | p95 A → B (ms) | p99 A → B (ms) |
| --- | ---: | ---: | ---: |
| GET /books | 21.82 → 21.45 | 33.31 → 32.46 | 41.98 → 40.06 |
| Authorized PATCH /books/1 | 22.71 → 22.25 | 28.37 → 27.44 | 31.99 → 33.85 |

The table reports medians of per-run percentiles. Paired 95% bootstrap
intervals for both p95 and both p99 comparisons include zero. The PATCH p99
column increased while the median of paired p99 effects was −1.08%; these
are different summaries of variable runs. Neither is evidence of an
attributable performance change in identical runtime code. This is not
concurrent throughput, TLS, or production-capacity evidence.

Reproduction bundle: `KaririCode-Examples-85-Mutation-Benchmark.zip`;
SHA-256 `0e03cab76360afd945ed1c5d149de50e9258b1063981bce050260ac8204ec6ff`.

## Admission follow-up

The [test commit `3036796`](https://github.com/KaririCode-PHP/examples/commit/303679674890cb3f6532af30e14b30eaa6b06e91)
covers stale PATCH, unchanged writes on invalid input, paging bounds, and
normalized subscription output and rejection over the console. Runtime PHP,
manifests, lockfiles, and CI controls were not changed.

| Measure | Earlier candidate | Test commit (local PHP 8.4.28) |
| --- | ---: | ---: |
| PHPUnit tests / assertions | 21 / 80 | 31 / 133 |
| Line coverage | 241/257 (93.77%) | 244/257 (94.94%) |
| Mutants generated / killed / escaped / uncovered | 249 / 129 / 99 / 21 | 249 / 150 / 80 / 19 |
| MSI / covered MSI | 51.81% / 56.58% | 60.24% / 65.22% |

The official DevKit 1.9.1 `quality` run passed all four tools locally.
Production complexity stayed within budget (60 methods, zero accepted breaches);
`perf:audit` reported no findings across 21 files. Infection 0.35.10 with
PCOV, one thread, all `src` and `--with-uncovered` completed in 23 s
(30 MiB reported by the tool). Exit 1: both thresholds are 80%.
Zero errors, syntax errors, timeouts, skips, or ignores; no equivalence
classification. Mutation and coverage were not repeated on PHP 8.5.

The complementary PHP 8.4.28 loopback measurement covers two ordinary
rejection contracts on the unchanged runtime (A `f2123ae`, B `63f6f72`).
Each scenario used six alternating AB/BA pairs, 100 samples per arm and
stable seeded storage. All 2,400 responses had the expected status and
the stored JSON was unchanged after every arm. Values are medians of run
percentiles, in milliseconds; this is not a capacity or equivalence test.

| Scenario | p50 A → B | p95 A → B | p99 A → B |
| --- | ---: | ---: | ---: |
| Anonymous edit, HTTP 401 | 17.96 → 18.18 | 22.98 → 23.62 | 26.99 → 28.09 |
| Authorized invalid edit, HTTP 422 | 25.66 → 25.72 | 35.50 → 36.19 | 40.62 → 41.49 |

The successful-path HTTP and Cachegrind baseline measurements above still
describe the unchanged runtime; neither throughput under load nor peak app
memory nor dependency-fault latency is established here.

The [previous admission run](https://github.com/KaririCode-PHP/examples/actions/runs/50616675776)
checked out test merge `3a1f6981fc95f1b110a508cf6b2dd2ea5cb35d10` on
both versions; the run's PR head was `63f6f72`. Both jobs reported 18/18
manifests, dependency audits and SBOMs approved; 18/18 formal component checks
nonzero. All five apps stopped at incomplete ASVS evidence. Local
`composer security` again stopped with exit 2 for each app, starting with
`04-auth`, without running providers. The proposed medium policy was
validated against the DevKit v1.9.1 schema but is **not approved**.
The [owner handoff](security-evidence-owner-review.md) distinguishes app
declaration checks from labs and fixtures and lists the action needed for
trusted revision-bound evidence. The public CI runs for the test commit
are [behavior and quality](https://github.com/KaririCode-PHP/examples/actions/runs/50617633105)
and [admission](https://github.com/KaririCode-PHP/examples/actions/runs/50617633092).

**NO-GO:** MSI and covered MSI are below the floor, and approved ASVS
evidence and a verified publishing path are missing. Keep the PR in draft.

Reproduction archive: `KaririCode-Examples-85-Admission-Follow-up.zip`,
SHA-256 `2b5f7dd30a4e7d4353d0eb673d3860fba013eabda7c5617174eb10ffe8ba16b2`.
