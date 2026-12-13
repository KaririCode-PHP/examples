# KC-19 · Synthetic release rehearsal

**Decision on 2026-12-13 — lab passed, production on hold.** This is an exercise for the orders example. It grants no production access, SLA, support window or independent security certification.

## Reproduce

Use a full checkout containing both pinned revisions. Use Linux with Git, tar, Python 3.10+, PHP 8.4 with the locked extensions, Composer 2, and PostgreSQL 17 client tools. Point libpq at an isolated, disposable PostgreSQL 17 instance with a test administrator. The drill creates two random databases and a temporary role. Never target a shared or production cluster. CI runs the tools inside the PostgreSQL service container.

```sh
python3 -B starter/pilot/rehearse.py /tmp/orders-evidence
cd /tmp/orders-evidence
sha256sum -c SHA256SUMS
```

Choose a new directory each time. Review the audit, CycloneDX library inventory, OpenAPI document, provenance, raw timings and hashes. The archives contain source and locked manifests. Install dependencies before use. Hashes provide integrity comparisons only. Establish authenticity through trusted Git history and the reviewed workflow. Changing the release pair requires updating both pins and reviewing migration assumptions.

## Scope and evidence

The comparison uses 74dc3e4 as the prior fixture and d4b43eb as the candidate. Both run in separate directories, with a copied customized operation. The candidate adds the recipe lock through fresh generation. Compare the exported contract, Composer lock and compiled boot before enabling traffic. Exercise the old application again with its own build after recovery. The PostgreSQL drill is separate from the CLI quote. The fixture adds a nullable channel column and exercises both projections. It does not change the shipped database schema.

| Lab criterion | Local result on Linux x86_64, PHP 8.4.27, PostgreSQL 17.12 |
| --- | --- |
| Every sequential invocation returns the expected price | 150/150, 50 per phase |
| CLI p95 including process startup below 500 ms | Prior 22.50 ms, candidate 19.74 ms, rollback 23.80 ms |
| Recovery through rollback within 30 seconds | Database checks 174 ms, through all rollback probes 1,294 ms |
| No lost committed rows with writes paused | Five orders, two events, one pending, all five relations and sequence reconciled |
| Dependency and upgrade checks | 18 locked libraries, no Composer advisories or abandoned packages, matching exported contract |
| Candidate source archive SHA-256 | a94b024cdc32ecb1b845293bcc7f9b53561887b1de49d9d1421d4fc025c21eb5 |

These are exercise thresholds. The sample does not estimate service uptime or RPO with live writes. Repeated source packaging and compiled digests are checked on one executor. Worker, access, delivery, recipe and timeout tests run elsewhere in the same workflow. There is no concurrent serving, Redis, distributed failover, real canary traffic or external alert delivery in this profile.

## Incident and rollback

Pause writes and publishing, drain workers and preserve the prior code, dependencies and compiled cache together. The rehearsal injects an incorrect total in synthetic source data after the backup. A digest mismatch triggers recovery. Restore into an empty database, compare receipts, orders, outbox, fulfillment, dispatch and the sequence. Verify tenant isolation under a restricted role. Retain the additive column. Keep pending events pending until reconciliation by event ID. Switch back to the previous application and verify the synthetic price. Keep traffic paused if any check fails.

For reproducible public defects use a sanitized repository issue with commit, profile and failing stage. Keep private incidents and evidence out of public issues. No on-call rotation or response commitment is established here.

## Privacy and promotion review

Only synthetic inputs are allowed. The dump stays in memory and both test databases are dropped. Evidence contains timing data, public dependencies, versions, source and synthetic contracts. Never include credentials, request bodies, database dumps or real identifiers. Tenant and actor information, recovery copies, dead letters and access records require restricted access and agreed retention before real use. Hashing identifiers alone does not anonymize them.

Hold expansion until named service owners, incident routing, support window, privacy retention, production load and recovery objectives are confirmed. Require a reviewed list of outstanding critical issues, independent operational and consumer sign-off, and a real deployment rehearsal before promoting any production profile.
