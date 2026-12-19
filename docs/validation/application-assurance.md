# The five generated applications: assurance review

**Assessment status: incomplete.** This file scopes an assessment; it is not a
conformance declaration for these applications, the Framework, or their users'
deployments. Evidence below exists in source and is repeated by
[Framework examples](../../.github/workflows/framework-examples.yml). The
[critical gate](../../.github/workflows/critical-conformance.yml) also requires
the official declaration and configuration checks on each application.

## ARFA 1.3 architectural review

All five starters use synchronous HTTP/CLI composition. There is no
application requirement for a non-blocking runtime or adaptation across
requests. Core is the assessment target, not the achieved level.

| Principle | Evidence in the generated apps | Status |
| --- | --- | --- |
| P1 immutable state | Each `SubscribeInput` is a readonly DPO; `SubscribeFlowTest::acceptsAValidPayload` checks that the pipeline produces that type. This does not establish the semantics of every mutable runtime or persistence object. | Partial |
| P2 synchronous composition | `SubscribeFlowProvider` wires preparation and a synchronous stage. The flow tests in all five apps run real payloads and reject malformed field types. | Demonstrated for the sample flow only |
| P3 adaptive control | These examples do not claim adaptive control. Core treats this capability as recommended; the examples must not market it as implemented. | Not demonstrated |
| P4 protocol independence | Each `SubscribeFlowTest` exercises the HTTP adapter and the console adapter. The order workflow also compares the same successful order over HTTP and the console. | Demonstrated for those use cases only |
| P5 correlated observability | A health check, error response, or warning logger does not prove the four correlated signals specified by KaririCode §3 P5. The separate refund trace lab does not qualify the five apps. | Open in 5/5 |

The release assessment needs a policy and actual correlated evidence on a
success path and a handled failure through the generated application, not
merely the presence of a telemetry dependency. Do not add an ARFA level
while P5 remains open.

## Security boundaries and current evidence

The local caller and these applications are separate trust zones. Request
inputs (JSON, headers and identifiers), the local environment, application
storage and Composer dependencies cross that boundary. The HTTP server and
credentials in the tutorial are for a local development exercise, not
deployment defaults. Remote identity, TLS termination, hosted logging,
secret lifecycle and production infrastructure are outside these test runs,
not automatically exempt from an application's assessment.

| Application | Asset and decision at risk | Current executable evidence | Unverified boundary |
| --- | --- | --- | --- |
| 01 First app | Untrusted subscription fields and the HTTP error surface | `SubscribeFlowTest` checks field types, 422 and the Problem Details media type. `ApplicationTest` checks health and an unknown route. | Production error/log disclosure and operational configuration. |
| 02 Place order | Prices must come from the server-side catalog | `PlaceOrderFlowTest` checks catalog pricing and rejection; CI validates HTTP/CLI output agreement and an unknown SKU's 422. | Full input-policy inventory and application security provider run. |
| 03 REST API | Catalog consistency across client edits | CI checks invalid payload 422, stale conditional write 412, and current representation. OpenAPI export reconciles route and public contract. | Deployment access policy and runtime data separation. Public demonstration routes are not production write authorization. |
| 04 Auth | Credential boundary and action-level authorization | `BookPolicyTest` checks role decisions. CI verifies anonymous and invalid-key rejection, denial of an editor's deletion, and permitted admin deletion with synthetic keys. | Production key issuance, rotation, storage, transport and full identity control review. |
| 05 Data | Persistent state and conditional writes | `BookResourceTest` verifies input rejection and stale-version refusal. CI checks that migration preview does not create tables, exercises the SQLite CRUD path, and verifies rollback. | Production DB privileges, isolation and error/log handling. |

This is a test-to-risk crosswalk, not a list of ASVS controls that have
passed in full. [OWASP ASVS 5.0.0](https://github.com/OWASP/ASVS/releases/tag/v5.0.0)
requires review of applicable requirements against the actual deployment
scope. Assigning the level needs a reviewed requirement-ID-to-test map, a
documented reason for each non-applicable requirement, and a complete §24
security provider run bound to the candidate and to its owner policy.
Dependency audits, the credential scan, SBOM and the kernel tests are
separate supporting evidence; none substitutes for that provider run.

## Admission and remaining decisions

- Every application must first pass its official declarative and
  configuration checks. Filling the fields with unproven levels is not a
  valid fix.
- The thirteen non-application scopes use their actual functional workflow,
  locked dependency audit, credential scan and SBOM. These tests do not
  certify the scope as a component. In particular, a comparator or historical
  fixture is not promoted to a KaririCode application by sharing its audit job.
- Release certification still requires the complete assessed scope, security
  evidence and independent G3 review. The application admission job is
  necessary, but not sufficient, to approve a release.
