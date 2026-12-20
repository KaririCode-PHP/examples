# 04-auth: ASVS 5.0 evidence worksheet

Status: **draft, partial, not an attestation**. This worksheet is for owner
review, not a policy input. The selected level, deployment scope, signed-off
applicability and final verdict are all open.

Inspected candidate: [`e53de6e`](https://github.com/KaririCode-PHP/examples/tree/e53de6ef154383b9519df55566ab8d21be99a7a5/04-auth).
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

The exact inspected run of the [critical admission workflow](https://github.com/KaririCode-PHP/examples/actions/runs/50564988371) was red in PHP 8.4 and 8.5. This worksheet neither changes that verdict nor substitutes for a new run. An owner must approve the external configuration, policy and digests, then collect the six provider results, review the complete requirement map and record a verdict for the exact candidate. Do not declare an ASVS level or release while those steps remain open.
