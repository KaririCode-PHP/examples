# KC-26 · Orders evidence review, 13 December 2026

**Hold production promotion.** This snapshot maps 25 scenarios to 28 merged PRs
across seven repositories. Each row records the strongest evidence found and
its scope. A merge establishes integration only. No independent acceptance,
support window or conformance upgrade is granted here.

## Reproduction and scope

Review baseline `e721e66c6eafea18f852fb009ec15037cb5b8353`.
[Orders CI](https://github.com/KaririCode-PHP/examples/actions/runs/49178440135)
passed 16 jobs and [adoption CI](https://github.com/KaririCode-PHP/examples/actions/runs/49178440265)
passed one. See the [matrix](../../../.github/workflows/framework-orders.yml)
for PHP 8.4/8.5 and locked/lowest coverage. The CLI pin 8c175f5 and merged
da39bb9 share Git tree ad3c518c76f500fef0209af8b5d3c3b17ee1aeee.

Local subset rerun on Linux x86_64, PHP 8.4.27 and Composer 2.11.4.
Four requests, quote and outcome checks passed. ZIP integrity passed.
The remaining rows use source, merged PRs and existing run evidence.
The archive check does not repeat the benchmark.

```sh
composer -d framework-orders install --no-scripts --no-plugins
composer -d framework-orders test
unzip -tq results/kc23/comparison-evidence.zip
```

[Orders lock](https://github.com/KaririCode-PHP/examples/blob/211fc86f6ee8a8506b9f66bc20f1abf403b34dbf/framework-orders/composer.lock)
of that day, SHA-256 `6fa5e874ce5f10943980e6d32e49eb4895b4d6b5bdd3d719a5d62116ecf25905`.
Resolved versions include framework 4.4.0, HTTP and router 4.2.0,
dependency-injection 4.0.0, property-inspector 3.0.0, sanitizer 2.2.0,
transformer and validator 3.2.0, exception 2.1.0 and contract 2.16.0.
On `main` the commands above install newer versions.
The CLI minimum fixture uses contract 2.14.1. These are dependency versions.
The PRs may contain newer changes awaiting release.

## Scenario index

| Scenario | Merged changes | Evidence | Finding and remaining checks |
| --- | --- | --- | --- |
| KC-01 | [examples#2](https://github.com/KaririCode-PHP/examples/pull/2) | [tests.php](../../framework-orders/tests.php) | Four requests and one provider per boot across the PHP and dependency matrix. |
| KC-02 | [cli#9](https://github.com/KaririCode-PHP/cli/pull/9) | [generated.php](https://github.com/KaririCode-PHP/cli/blob/da39bb90c5d16a9167499f1378ebe4035ce13597/integration/dpo/generated.php) | Generated DPO attributes, password whitespace and regeneration. Recheck on the release CLI. |
| KC-03 | [examples#3](https://github.com/KaririCode-PHP/examples/pull/3), [framework#21](https://github.com/KaririCode-PHP/framework/pull/21) | [quote-test.php](../../framework-orders/quote-test.php) | Preparation and rejection paths. Keep privilege and processor counts in regression tests. |
| KC-04 | [examples#4](https://github.com/KaririCode-PHP/examples/pull/4) | [outcomes-test.php](../../framework-orders/outcomes-test.php) | Error mapping and mandatory write barrier. KC-01 covers 405 and Allow. |
| KC-05 | [cli#10](https://github.com/KaririCode-PHP/cli/pull/10) | [CheckEcosystemCommand.php](https://github.com/KaririCode-PHP/cli/blob/da39bb90c5d16a9167499f1378ebe4035ce13597/src/Command/Check/CheckEcosystemCommand.php) | Orders graph only. Refresh locked and minimum digests before expanding coverage. |
| KC-06 | [examples#5](https://github.com/KaririCode-PHP/examples/pull/5) | [baseline.py](../../framework-orders/benchmarks/baseline.py) | Harness present. CI runs a short probe. Retain a full baseline on the pilot executor. |
| KC-07 | [examples#6](https://github.com/KaririCode-PHP/examples/pull/6) | [TRIAL.md](../../starter/TRIAL.md) | Pending participant trial. Require 8 of 10 unaided first responses within 300 seconds. |
| KC-08 | [cli#11](https://github.com/KaririCode-PHP/cli/pull/11), [examples#7](https://github.com/KaririCode-PHP/examples/pull/7) | [m1.py](../../starter/m1.py) | Generator and channel parity exercised. Pending 8 of 10 unaided edits within 900 seconds. |
| KC-09 | [examples#7](https://github.com/KaririCode-PHP/examples/pull/7) | [Boot.php](../../starter/runtime/Boot.php) | Invalid configuration and diagnostic checks in M1. Repeat with deployment configuration. |
| KC-10 | [examples#7](https://github.com/KaririCode-PHP/examples/pull/7) | [Contract.php](../../starter/runtime/Contract.php) | OpenAPI and consumer fixture in M1. Test the previous deployed consumer before promotion. |
| KC-11 | [examples#7](https://github.com/KaririCode-PHP/examples/pull/7) | [m1.py](../../starter/m1.py) | Transport metrics and sink failure exercised. Review exported labels in the pilot. |
| KC-12 | [examples#7](https://github.com/KaririCode-PHP/examples/pull/7) | [m1.py](../../starter/m1.py) | Dynamic and compiled probes include time and peak memory. Retain measurements on target hardware. |
| KC-13 | [examples#8](https://github.com/KaririCode-PHP/examples/pull/8) | [access-test.php](../../starter/access-test.php) | HTTP and console access controls in the sample. Recheck with real identity and rate limits. |
| KC-14 | [examples#9](https://github.com/KaririCode-PHP/examples/pull/9) | [test.php](../../starter/postgres/test.php) | PostgreSQL isolation, rollback and 409. Qualify the deployed cache independently. |
| KC-15 | [examples#10](https://github.com/KaririCode-PHP/examples/pull/10) | [worker-test.php](../../starter/postgres/worker-test.php) | 10,000 sequential requests and retirement on failed cleanup. Concurrent serving remains unqualified. |
| KC-16 | [examples#11](https://github.com/KaririCode-PHP/examples/pull/11) | [delivery-test.php](../../starter/postgres/delivery-test.php) | Concurrent retry, rollback and duplicate delivery. Reconcile actual downstream effects before release. |
| KC-17 | [examples#12](https://github.com/KaririCode-PHP/examples/pull/12) | [remote-test.php](../../starter/postgres/remote-test.php) | Time budget and permanent failure against a stub. Validate real dependency limits. |
| KC-18 | [examples#13](https://github.com/KaririCode-PHP/examples/pull/13) | [recipe-test.py](../../starter/recipe-test.py) | Repeat installation, conflicts and reversal. Recheck against the candidate template. |
| KC-19 | [examples#14](https://github.com/KaririCode-PHP/examples/pull/14) | [README.md](../../starter/pilot/README.md) | Production on hold. Paused-write recovery exercise only. Require live objectives and independent acceptance. |
| KC-20 | [examples#15](https://github.com/KaririCode-PHP/examples/pull/15) | [test.py](../../transports/test.py) | Four loopback transports including a Python gRPC bridge. Repeat authorization parity at the deployed boundary. |
| KC-21 | [examples#16](https://github.com/KaririCode-PHP/examples/pull/16) | [README.md](../../optional/README.md) | Separate SSE, WebSocket, HTML and batch fixtures. Test resource release with pilot load. |
| KC-22 | [examples#17](https://github.com/KaririCode-PHP/examples/pull/17) | [README.md](../../optional/panel/README.md) | Pending five-person study. Keep terminal inspection as default until benefit and privacy are verified. |
| KC-23 | [examples#18](https://github.com/KaririCode-PHP/examples/pull/18), [examples#19](https://github.com/KaririCode-PHP/examples/pull/19) | [README.md](../../results/kc23/README.md) | 15 HTTP pairs. Lower throughput and higher median p95 for this assembly. Profile boot separately before attributing cause. |
| KC-24 | [framework#22](https://github.com/KaririCode-PHP/framework/pull/22), [specification#10](https://github.com/KaririCode-PHP/specification/pull/10) | [arfa-integrity.php](https://github.com/KaririCode-PHP/framework/blob/1c96c640323f505a4c0bc9167ab97deb1b5dfc74/benchmarks/arfa-integrity.php) | Legacy vector and tamper test. Preserve SHA-256 and Core. Erratum remains a proposal. |
| KC-25 | [examples#20](https://github.com/KaririCode-PHP/examples/pull/20), [documentation#30](https://github.com/KaririCode-PHP/documentation/pull/30), [tutorial#12](https://github.com/KaririCode-PHP/tutorial/pull/12), [.github#2](https://github.com/KaririCode-PHP/.github/pull/2) | [check.py](../../adoption/check.py) | Three public paths checked. Devkit configuration only. No new support guarantee. |

## Proposed M4 follow-up

1. KC-27 · Run the [two timed trials](../../starter/TRIAL.md) with ten newcomers.
   Record every attempt anonymously and score each task separately.
   Evaluate the optional viewer separately with five participants before adoption.
2. KC-28 · Select a real pilot operation, named owners, incident route,
   support window, expected load, availability, latency and recovery objectives.
3. KC-29 · Block promotion on any cross-tenant access or unauthorized effect.
4. KC-30 · Measure sustained load, memory and boot cost against pilot limits.
5. KC-31 · Rehearse recovery with writes, reconcile events and record elapsed
   time and lost data against agreed limits. Verify rollback to the prior release.
6. KC-32 · Freeze the candidate lock, component releases, SBOM and build hashes.
   Repeat compatibility tests for minimum, locked and prior consumer versions.
7. KC-33 · Record ARFA evidence independently per level and runtime.
8. KC-34 · Build a release candidate only after critical findings are resolved.
9. KC-35 · Require independent consumer and operations review of each profile
   before expanding traffic. Preserve the previous verified build for rollback.
