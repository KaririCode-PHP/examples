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
  Provide the files and the independently pinned digests in the trusted
  owner directory, or override complete pairs as described below. Use a
  verified DevKit and a fresh evidence directory outside the checkout.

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

## Run the five-app gate with distinct provider configs

On an isolated Linux runner, use the default owner directory
`/etc/kcode/asvs`, or set `KCODE_ASVS_OWNER_INPUTS_DIR` to another trusted
directory outside the checkout. Provision `<app>.config.json` and
`<app>.config.sha256` for each application, and `policy.json` and
`policy.sha256` for the shared policy. Each digest file contains one
independently approved lowercase SHA-256 value. Configure the canonical
approved Psalm launcher for each application. Keep the owner directory
and the independent digest source read-only to candidate execution.

For a single-app job using the default document paths, an alternative to
digest sidecars is to put just `KCODE_ASVS_CONFIG_SHA256` and
`KCODE_ASVS_POLICY_SHA256` in the protected owner's `.env`. In the
five-app gate, use a distinct config digest file per application; the shared
policy digest may still be set in the protected file.

If paths differ, set complete `KCODE_ASVS_CONFIG` / `KCODE_ASVS_CONFIG_SHA256`
or `KCODE_ASVS_POLICY` / `KCODE_ASVS_POLICY_SHA256` pairs in the protected
owner directory's `.env` file. Explicit process environment pairs take
precedence; partial pairs fail. The application's `.env` is never read for
admission. The default paths do not create files or approve a policy.

Run `bash tools/critical-conformance.sh /path/to/kcode.phar /fresh/evidence --arfa=optional`
from the clean reviewed checkout. A missing app config or digest leaves that
app blocked; it does not fall back to another app's config or silently skip
its gate. The public pull request workflow has no owner files. Run the
trusted assessment out of band; do not copy the owner files into the PR
or inject them into the public workflow. For a single-app assessment, use
the direct `composer security` run described above.

## 4. Match the GitHub check to the evaluated tree

The [admission run for PR #85](https://github.com/KaririCode-PHP/examples/actions/runs/50616675776)
was associated with PR head `63f6f72ca3a72a03e450aac5e2a9656a55481d30`.
Both jobs actually checked out `3a1f6981fc95f1b110a508cf6b2dd2ea5cb35d10`,
the test merge into base `5eafcfbb93e6a9c13b20b2bf564109280124b9eb`.
Use the actual checkout SHA in `revision.txt` and the source archive digest for
the reviewed run. Head, base and test merge must be recorded separately; if
the candidate changes, collect new evidence.

The public workflow checks out the event's exact `github.sha` and supplies it
as `KCODE_EXPECTED_REVISION` to the collector. For an independent assessment,
supply that variable from the trusted job's reviewed candidate SHA, not from
a file in the checkout. The collector rejects a mismatched or dirty checkout
before running and rechecks it before writing the combined decision. This
guards against mistakes and workspace drift; it is not a substitute for a
trusted runner or the authorized publisher. The [GitHub required-check
documentation](https://docs.github.com/en/repositories/configuring-branches-and-merges-in-your-repository/managing-protected-branches/troubleshooting-required-status-checks)
describes when the test merge status takes precedence.

An owner or repository administrator must identify the authorized isolated
runner and the approved publishing identity, and verify the effective branch
protection, including inherited rules. A successful private run alone does
not satisfy the existing public workflow. If an existing trusted publisher is
available, confirm the intended check name, GitHub App source and commit with
the administrator before it publishes a result. It must validate the source
identity and complete, approved provider and applicability evidence before
publishing. Keep publishing credentials out of the job that installs or runs
the candidate. Do not make the public workflow privileged or replace failing
checks with manual success. Until an approved path exists, preserve the denial.

## 5. Initial ASVS review queue

The rows below are review leads, not a completed applicability map or
approval. Start with ASVS 5.0.0 Level 1 as a planning target only; the owner
must confirm the target and deployment boundary separately for each app.
The behavior evidence is from the [Framework examples run](https://github.com/KaririCode-PHP/examples/actions/runs/50616675817)
on the test merge above. Validate all other requirements against the
[official ASVS 5.0.0 catalog](https://github.com/OWASP/ASVS/releases/tag/v5.0.0),
with an identified reviewer and evidence for each applicable control.

| App and boundary | ASVS 5.0.0 | Applicable because | Observed and still open |
| --- | --- | --- | --- |
| `01-first-app`: HTTP error responses | 16.5.1 | External callers receive responses from the exception boundary. | Local generic-response fail-closed checks provide partial evidence; verify production diagnostics and every public entry point. |
| `02-place-order`: HTTP and console order inputs | 2.2.1 | SKU and quantity arrive from outside the use case. | The workflow checks transport parity and HTTP 422 for an unknown SKU. Review the complete accepted ranges and validation of all inbound shapes. |
| `03-rest-api`: catalog mutations | 8.2.1 | This example exposes operations that add, edit or delete data. | The workflow proves stale-write handling, not function authorization. Decide the deployment trust boundary; ETags alone do not authorize mutations. |
| `04-auth`: catalog permissions | 8.2.1 | Public reads and restricted writes have different policies. | See the [route worksheet](04-auth-asvs-evidence-worksheet.md) for the observed denials and real persistence checks. Review other requirements and deployment controls separately. |
| `05-data`: API writes and database lifecycle | 8.2.1 | Mutations and migration controls operate on persistent data. | The workflow exercises preview, rollback and stale edit/deletion rejection, then checks the actual SQLite row. This is persistence evidence, not caller authorization or simultaneous-writer isolation. Verify which principals may write or run migrations in the target deployment. |

The tested manifests, dependency audits and SBOMs passed for all 18 scopes
on both PHP minors. The five generated apps have the required root quality
configuration but lack ARFA and ASVS declarations; ARFA is optional in the
educational admission comparator, not in the official `spec:check` verdict.
The other 13 scopes also lack component quality declarations or root configs.
Their behavioral runs are distinct evidence; no ASVS applicability decision
or KaririCode certification is inferred for a lab, comparator, or fixture.

