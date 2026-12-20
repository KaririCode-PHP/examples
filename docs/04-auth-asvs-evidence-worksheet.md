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
| Performance | Production source unchanged | No findings in 21 source files | DevKit `perf:audit`, `04-auth`; static audit, not a latency benchmark |
| Mutations | Not established | Not measured | Infection is not in the locked app/toolchain; no mutation score or equivalent claimed |
| Architecture and dependencies | Existing architecture | No new production lines, classes, interfaces or dependencies | Three changed files relative to both parents' combined content: test, README and CI matrix |
| Manifest, dependency audit and SBOM | 18/18 passed for each PHP | 18/18 passed for each PHP | `results.tsv` in both critical-admission artifacts; includes five apps, ten labs, two comparators and one legacy fixture |
| Spec and ASVS | Blocked | Blocked | `spec:check` exit 1 in all 18 scopes. ASVS exit 2 in five applications; other scopes are not app assessments or declared conformant. |
| CI PHP 8.4 / 8.5 | Critical admission red / red | Critical admission red / red | Separate from both green auth behavior and quality lanes |

The local live server also returned 201 for fixture creation, 401 for an
anonymous edit without changing the persisted file, and 200 for the editor
with the new value on disk. The read-only credential exists only in the
test: no new role configuration or production route was added.

**NO-GO.** Run the six official providers on the approved isolated runner
and review application applicability, including deployment controls, for the
final source revision. The public check cannot infer approval from an
out-of-band run: the owner must establish how the required check receives a
reviewed, revision-bound result without exposing private inputs. No ASVS
level, approval, release, or merge is implied.
