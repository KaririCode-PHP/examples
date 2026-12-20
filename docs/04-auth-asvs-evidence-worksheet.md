# 04-auth: ASVS 5.0 evidence worksheet

Status: **draft, partial, not an attestation**. This worksheet is for owner
review, not a policy input. The selected level, deployment scope, signed-off
applicability and final verdict are all open.

Inspected candidate: [`36d793e`](https://github.com/KaririCode-PHP/examples/tree/36d793e516fb4d2e30efedd8f52d05a50a21453a/04-auth).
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
| `GET /books/{id}` | Public read by ID | The policy maps no GET action; record a separate anonymous known-ID and unknown-ID assertion for this app. |
| `POST /books` | Editor or admin | Live CI checks no key and invalid key (401) and editor (201); record a separate admin assertion. |
| `PATCH /books/{id}` | Editor or admin | The unit decision covers editor; route-level allow and deny checks remain open here. Verify that a denied edit leaves state unchanged. |
| `DELETE /books/{id}` | Admin only | Live CI checks editor denial (403) and admin success (204). |
| `POST /subscriptions` | Public validation demo; not a persisted subscription | The HTTP edge returns the prepared result. The current stage returns its input, binds no persistence or sender, and the flow disables retention. Confirm public access is intended. If any side effect is added, review abuse controls and privacy before carrying this rationale forward. |

The [HTTP smoke workflow](../.github/workflows/framework-examples.yml) also
checks the local server log for expected security events without fixture
credentials or request fields, and verifies that the checker rejects a
synthetic unsafe log entry. This does not prove that a production log sink
is configured safely.

## Current disposition

At the inspected SHA, [Framework examples](https://github.com/KaririCode-PHP/examples/actions/runs/50612787346)
passed and [critical admission](https://github.com/KaririCode-PHP/examples/actions/runs/50612787372)
failed on PHP 8.4 and 8.5. For `04-auth`, manifest validation, dependency
audit, and SBOM generation returned 0; official `spec:check` returned 1 and
automated security evidence was incomplete (2). See the
[exploratory six-provider run](validation/examples-asvs-diagnostic-2026-12-20.md)
for separately observed provider gaps. Neither the smoke test nor a successful
scanner run establishes an ASVS level.

The next owner-reviewed run must bind the policy digests, provider verdicts and
applicability decisions to the final candidate. Leave unverified controls open;
do not add an ASVS declaration or merge on these results.
