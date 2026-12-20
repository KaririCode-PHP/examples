# Owner review: example application security evidence

This is a handoff checklist, not an approved scanner policy, an ASVS declaration,
or a release approval. It applies to the five generated applications in this
repository. Library walkthroughs and comparator fixtures are not certified by
it. The optional educational ARFA setting never relaxes application security.

## 1. Approve the trusted runner inputs

Use [Specification 4.8.1 §24](https://github.com/KaririCode-PHP/specification/blob/v4.8.1/spec/04-Security.md#24-security-conformance-gate)
and the [DevKit provider guide](https://github.com/KaririCode-PHP/devkit/blob/v1.9.1/docs/security/SECURITY-SCAN.md).
Keep the versioned owner documents and independently pinned digests outside
the checkout. Do not accept a pull request's configuration as its own policy.

- Required providers: `composer-audit`, `composer-audit-toolchain`, `gitleaks`,
  `psalm-taint`, `semgrep`, and `semgrep-config`.
- Blocking threshold: `medium` or stricter. The provider guide's illustrative
  `high` threshold and optional configuration-scanning provider are not suitable
  for this gate.
- Pin actual tool versions and executable SHA-256 digests. Resolve executable
  paths on the trusted Linux runner before approving the config. Use a fresh,
  isolated runner for candidate code without deployment credentials or write
  access to the owner documents. Do not add release credentials to pull-request
  workflows or use a privileged trigger to run unreviewed candidate code.
- Validate the owner files against the DevKit configuration and policy schemas.
  Supply the files and approved digests through `KCODE_ASVS_CONFIG`,
  `KCODE_ASVS_CONFIG_SHA256`, `KCODE_ASVS_POLICY`, and
  `KCODE_ASVS_POLICY_SHA256`. Use a verified DevKit and a fresh evidence
  directory outside the checkout.

## 2. Record what each example actually demonstrates

These are review starting points, not a requirement-to-test map or results.
For each application, record the ASVS version, proposed level, published
requirement identifier, applicability and rationale, exact evidence or test,
candidate SHA, verdict, and reviewer. Record unmet applicable requirements as
open. Assess deployment controls separately from the tutorial's application
scope; do not mark a control inapplicable merely because the example omits it.

| Application | Evidence to inspect first | Decision still required |
| --- | --- | --- |
| `01-first-app` | Generic HTTP errors and separation from diagnostics | Define production exposure and verify runtime configuration |
| `02-place-order` | Input validation and parity between HTTP and console | Review which callers may invoke order operations |
| `03-rest-api` | Request parsing, problem details and conditional writes | Review access policy for every exposed write; ETags are not authorization |
| `04-auth` | Missing credentials, denied writes, backend failure and sanitized audit events | Review credential lifecycle, identity-to-action boundaries and deployment transport |
| `05-data` | Persistence, migration preview, rollback and failure behavior | Review database privileges, parameter binding, and applicability of tenant isolation |

## 3. Run and retain evidence

Start with `04-auth`, which exercises explicit authentication and
authorization boundaries. From a clean candidate checkout with dependencies
installed from the committed locks, run `composer security` in that app. Repeat
for the other four, using a distinct `KCODE_ASVS_EVIDENCE_DIR` for each. Keep
scope, PHP version, repository SHA, source digest, owner-input digests, the
provider verdict, and the reviewed requirement map together. Preserve normalized
JSON and SARIF in an owner-approved evidence store and review them before
sharing publicly.

| Result | Decision |
| --- | --- |
| Exit 0 | Automated checks passed for that run. It does not establish ASVS on its own. |
| Exit 1 | A blocking finding or an execution step failed. Inspect the recorded stage and remediate. |
| Exit 2 | Evidence is incomplete or the gate refused its inputs. Fix the infrastructure or evidence and rerun. |

Do not write `extra.kariricode.asvs.level` to make a check pass. Add a
declaration only after the owner reviews the applicability map and the actual
evidence for the claimed scope and level. Keep the release blocked where
evidence is absent, stale, or does not match the candidate.
