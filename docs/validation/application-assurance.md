# The five generated applications: assurance review

**Assessment status: incomplete.** This file scopes an assessment; it is not a
conformance declaration for these applications, the Framework, or their users'
deployments. Evidence below exists in source and is repeated by
[Framework examples](../../.github/workflows/framework-examples.yml). The
[critical gate](../../.github/workflows/critical-conformance.yml) also runs the official declaration and configuration checks on each application.

Its machine report separates `application_declarative_gate` from each
application’s `application_security_gate` and their combined local admission
result. The collector does not establish `release_certification` or assess
three separate evidence sets: target-runtime four-signal P5, a reviewed ASVS
applicability/test map, and the complete owner-controlled G6 verdict. A green manifest cannot turn any of those
into proof. This is not a waiver and does not change the existing exit
criteria for the official specification check.

### Mandatory automated ASVS security checks

All five starters provide the same generated `composer security` entry
point and a baseline fail-closed test. The critical workflow runs it for
each application and records `asvs_automated` independently from the
DevKit declaration report. Absent owner configuration or actual provider
completion is an incomplete check, not a pass. No ARFA option affects it.
See each generated `SECURITY.md` for the protected inputs and the six
required providers. Even a successful automated check does not attest
that the applicable ASVS requirements were assessed.

### ARFA declaration policy for examples

Direct invocations default to `--arfa=required`. The Examples CI opts
into `--arfa=optional` for its teaching applications:

```sh
bash tools/critical-conformance.sh /path/to/kcode.phar /new/evidence-directory --arfa=optional
```

The adapter accepts only the official, explicit **undeclared** ARFA
result as `not-claimed`. A missing check, invalid declaration, incomplete
official report, failure in another check, or missing ASVS declaration
still blocks admission. It preserves the official exit code and report.
This local Examples policy does not change the KaririCode Specification,
the DevKit verdict, the target deployment requirements or release
certification. Use `--arfa=required` to apply the strict declaration
gate to a certified candidate.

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
| P5 correlated observability | A health check, error response, or warning logger does not prove the four correlated signals specified by KaririCode §3 P5. The generated-app matrix correlates tracing, metrics and logs for two HTTP outcomes in each application. A separate native sampler now demonstrates the fourth signal for controlled batches, not default runtime instrumentation. The separate refund trace lab does not qualify the other apps. | Open in 5/5 |

### Generated application correlation matrix

The [shared probe](../../tools/assurance/generated-app-observability.php)
boots each real HTTP kernel with the standard Observability provider and
tracing middleware. The workspace lock supplies Observability 6.1.0 for
the probe; the other applications do not gain a runtime dependency.
The observation layer records a metric exemplar and an enriched log for
each response. It verifies both against the span, rejects a link to the
other request, checks fixture fields and the synthetic API key do not
appear in the captured signals, and checks the context is clean afterward.

| Application | Accepted outcome | Rejected outcome |
| --- | --- | --- |
| 01 First app | Subscription accepted (200) | Invalid email type (422) |
| 02 Place order | Known SKU priced (200) | Unknown SKU (422) |
| 03 REST API | Book added (201) | Invalid price type (422) |
| 04 Auth | Synthetic editor key permits a write (201) | Missing key (401) |
| 05 Data | Book persisted in a migrated temporary SQLite database (201) | Invalid price type (422) |

This matrix verifies three signals and never starts a profiler. It is
not a P5 or ASVS admission claim, and does not configure monitoring in
the examples' production entry points. Run
`composer observability:verify -- 02-place-order` after installing both
locks to replay the order case. The workflow prepares synthetic credentials
and a migrated SQLite file for 04 and 05, and retains only the outcome JSON.
The optional native stack proof
below remains scoped to the first application.

### First-app pilot

[`RequestCorrelationTest`](../../01-first-app/tests/Assurance/RequestCorrelationTest.php)
wraps the unmodified PSR-15 application kernel with the stock
`TracingMiddleware` and a test-only subscription observer. Services come
from the registered and booted `ObservabilityServiceProvider` in KaririCode
Observability 6.1.0, including its real context-aware log processors.
The observer records a subscription histogram with an explicit exemplar;
the stock HTTP metrics middleware does not add that exemplar. A successful subscription (200)
and an invalid subscription (422) each produce a server span, a histogram
exemplar and a structured log with matching trace/span IDs. A second
request gets its own trace and no active span remains after either request.
The fixture looks for a sentinel in the request body and a custom header and checks it does not appear in the collected signals. This is not a general payload or URL redaction claim. Changing the recorded exemplar span
ID makes the test fail. The dependency is development-only and does not
alter the scaffold generated by default.

The repository-root `composer.json` locks the DevKit launcher as a
workspace development dependency. No application runtime dependency is
added. Run `composer profiling:audit` for the static algorithmic audit
and `composer profiling:first-app` for the native-sampling fixture.
Install the workspace and first-app locks first. The audit is not a
measurement of profiler overhead or a substitute for native sampling.

The optional [native profiling harness](../../tools/assurance/first-app-profile.php)
uses the same Observability provider for traces, metrics and logs, and runs Excimer 1.2.3 across three sequential process windows
(200, 422, 200), each containing 2,048 real kernel calls. Each window
must have sampled stacks containing `HttpKernel::handle` and matching
profile, trace, metric-exemplar and log identifiers. The harness flushes
at both boundaries without restarting the sampler; only counts and
status are reported. A missing extension is an incomplete result and
the dedicated workflow checks that it fails.

The unit of the native profiling proof is the **batch**, not an
individual request or a deployed worker. No backend exporter, production
instrumentation, CLI transport, PHP 8.5 profiler, overhead budget or
other application is qualified by this test. Elapsed request time is
still only a histogram measurement. KaririCode §3/E-038 is not satisfied
merely because the experiment forms four correlated signals.

In the original pilot (before provider composition), Linux with PHP 8.4.28 repeated
the three windows 15 times. All 45 windows contained native kernel stack
samples (5–48 per window). The test rejected an absent extension and an
intentionally wrong exemplar span ID. Sample counts establish presence
only; they are not throughput, latency or profiler-overhead measurements.


The release assessment needs a policy and actual correlated evidence on a
success path and a handled failure through the generated application, not
merely the presence of a telemetry dependency. Do not add an ARFA level
while P5 remains open.

### Request-level attribution and paired overhead pilot

The [per-request proof](../../tools/assurance/first-app-request-profile.php)
uses the same unmodified PSR-15 kernel and obtains the tracer from the
Observability provider. It runs a fixed window of 3,600 requests for HTTP 200
and another of 3,600 for HTTP 422 at the same 5 ms cadence. The CI still
requires a native kernel sample from each class in every proof run.
The paired overhead and cadence experiments keep their original interleaved
200/422/200 workload. Excimer 1.2.3 flushes synchronously in the sampling event
when the buffer reaches one stack ([upstream implementation](https://github.com/wikimedia/php-excimer/blob/1.2.3/excimer.c)).
The callback reads the active span, verifies the sampled stack contains
the kernel, and records only request sequence, IDs and observation time
in process memory. It then checks against the independently recorded
request timeline and context. Idle/non-kernel samples are not attributed.
The negative control substitutes another request's span ID and must fail.
Only the coverage counts, not trace IDs, leave the process.

Historical pilot before provider composition, PHP 8.4.28 / Excimer 1.2.3 at 5 ms, 12 proof runs: **215 of
43,200 requests** had a sampled kernel stack (180 successful, 35 rejected);
the other 42,985 are explicitly unsampled. No cross-request attribution
was accepted. This is neither one profile per request nor a production
exported observability claim.

The [CI run that exposed the coverage gap](https://github.com/KaririCode-PHP/examples/actions/runs/50618975934/job/156192051217)
passed two mixed proofs but failed the third because one response class was
unsampled. In a local paired check (Linux, PHP 8.4.28, Excimer 1.2.3, one
logical CPU), both schedules passed 20/20 proofs. The minimum and median
sampled HTTP 422 counts rose from 1 and 4 to 3 and 8 with the fixed windows.
This is descriptive evidence, not a guarantee against sampling variance.
The deliberately wrong span ID still failed.

For cost, `composer profiling:overhead` runs 12 alternating AB/BA pairs
in fresh PHP processes, with 300 warmup and 3,600 measured requests per
arm. Both arms use the same statuses, kernel, tracer and request loop.
The instrumented arm additionally enables native sampling and attribution.
Wall/CPU cover the complete batch; per-request percentiles measure the
in-process interval around kernel handling, not client/network latency.
In that historical pilot, the medians of paired changes were **+5.91% CPU,
+4.43% wall, +2.66% p50, +9.19% p95, +1.75% p99**. Pair ranges crossed
zero; p99 alone ranged from −26.18% to +81.26%. Do not use the pilot as a
production overhead ceiling or select a default sampling interval from it.

The workflow validates each JSON artifact before uploading it. Composer's
quiet mode suppresses script output and is intentionally not used.
The next experiment should exercise the actual target runtime under
representative request durations and concurrency, after agreeing the
overhead budget. The other applications, runtime deployment, end-to-end
four-signal export and ASVS remain open.

### Solution for this workload: on-demand profiling, off by default

Run `composer profiling:recommend` to reproduce the decision. The command
compares 5, 20 and 50 ms against independent, profiler-off controls. For
each cadence it takes 12 AB/BA pairs at the same request counts and
uses a seeded, 4,096-draw paired bootstrap of the median. The one-sided
95th percentile of those bootstrap medians must be no more than **+3%
process CPU** and **+5% p95**; both response classes must be sampled in at
least **9 of 12** profiled arms. These are screening limits chosen for
this pilot, not a production SLO or simultaneous confidence claim across
three candidates. They do not change based on the outcome.

[Historical raw evidence before provider composition, PHP 8.4.28 / Excimer 1.2.3](evidence/first-app-profiling-cadences-php84.json):

| Period | CPU upper bound | p95 upper bound | Arms sampling 200 and 422 | Eligible for target canary |
| --- | ---: | ---: | ---: | --- |
| 5 ms | +2.03% | +7.47% | 12/12 | No: p95 |
| 20 ms | +11.92% | +28.46% | 8/12 | No |
| 50 ms | +3.60% | +5.22% | 1/12 | No |

The non-monotonic cost estimates are not evidence that a slower sampler
is intrinsically more expensive; the local process and scheduler are
noisy. Lower frequency also missed the rejected response in most 50 ms
runs. Default application behavior therefore stays **off**, with profiling
available in a bounded, explicitly initiated diagnostic run (the
`profiling:requests` Composer command for this app; the DevKit CLI
collector for trusted local workload scripts). A passing local screen
would only nominate a target-runtime canary; it would not enable the
profiler or approve release. Keep traces, metrics and logs separate from
optional profiler admission. This result does not close P5 or ASVS.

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

### Safe reporting for unexpected HTTP failures

All five HTTP boot files are generated from the same immutable kcli
candidate. They preserve the generic Problem Details response and record
only a fixed event and the exception type, via a configured PSR-3 logger
or the PHP error log. Raw exception messages, stacks and the exception
object are not sent. The kcli generation matrix tests both profiles
with a synthetic application failure under both sinks and a failed log
sink. This supports error handling and sensitive-log review; it does not
qualify all error paths or establish ASVS admission.

### 04 Auth: security-event evidence

The actual example now writes structured authentication and authorization
events through KaririCode Observability, not through the test-only observer.
[The HTTP log verifier](../../tools/assurance/auth-audit.php) checks an
invalid key, an anonymous write denial, an editor permitted to add a
book but denied deletion, and an admin allowed to delete it. It checks
same-request trace/span linkage and absence of the fixture credentials and
body marker in the server log. This is evidence for the example's API-key
flow against ASVS 5.0.0 16.3.1 and 16.3.2, not an application-wide verdict.
Deployment controls for protected log storage/transport, real credential
issuance and rotation still require separate evidence.

The [fail-closed suite](../../04-auth/tests/Auth/FailClosedHttpTest.php)
injects failures into credential verification and policy evaluation through
the real HTTP middleware. Both paths must reject before the write handler,
return generic Problem Details and omit the synthetic credential and
internal diagnostic. Run `kcode --no-docker test --group fail-closed`
from `04-auth`; the example workflow repeats it. This covers those two
fault boundaries only. It does not assert delivery or durability when
the deployed log transport is unavailable.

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
