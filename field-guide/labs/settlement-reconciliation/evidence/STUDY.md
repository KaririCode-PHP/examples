# KC-EX-R08 · Engineering record

**Decision:** add the second lab to Examples; reuse the current Field Guide job instead of creating a new CLI toolkit or modifying a component.

**What transferred from checkout:** persisted operation identity, an explicit transaction boundary, a reproducible failure before/after commit, and a durable-state oracle. **What changed:** a batch needs a digest-bound cursor and row attribution; a repeated source ID and a financial discrepancy are not the same decision.

**Evidence:** B01–B08, one negative control, a bounded synthetic file and a Composer lock on DataFlow v8.1.0, recorded on 2026-12-18. The lab has moved to DataFlow v8.2.0 since then: on 2026-12-29 the eight cases gave the same results, and the other files in this folder were not collected again. Pairs of workers are local OS processes, not a distributed batch runner. No benchmark or certification of a reusable service. The expected-order table is a frozen fixture; there is no financial posting.

**Remaining production questions:** account scoping, controls for rewrites and reissued reports, real provider formats, refund/fee/chargeback semantics, multicurrency rounding, operator approvals, external posting and a much larger streaming envelope. Evidence here supports documenting the pattern, not claiming those features.

Source notes and execution instructions are in [the lab README](../README.md).
