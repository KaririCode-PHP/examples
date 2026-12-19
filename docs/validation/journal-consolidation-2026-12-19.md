# Journal and Examples: cumulative validation candidate

Review branch only. Source PRs stay open, all historical checks and evidence refer to their original heads, and the CLI v5.4.0 tag remains frozen. Nothing here updates a publication registry or authorizes a merge.

| Source PR | Exact head | Passing source workflows | Scope |
|---|---|---:|---|
| [#71](https://github.com/KaririCode-PHP/examples/pull/71) | `d5dc8a61449b0daf0ee2f3301feb5f064158e055` | 6 | docs(journal): teach the kcli 5.4 flow boundary from scratch |
| [#72](https://github.com/KaririCode-PHP/examples/pull/72) | `a29283b13d57a766ebbd1157e3813d06f7fbb561` | 6 | Regenerate framework examples for kcli 5.4 |
| [#73](https://github.com/KaririCode-PHP/examples/pull/73) | `7bc5f502974fe3c2fc5f66880f378eee99fce52e` | 7 | Prove that two reservations cannot take the last unit |
| [#74](https://github.com/KaririCode-PHP/examples/pull/74) | `6e1d9a2ee07a084f43a35e43e466ed8e8f536eaa` | 6 | Teach resumable settlement reconciliation in the Journal |
| [#75](https://github.com/KaririCode-PHP/examples/pull/75) | `d46b012aa5f1ce645d9fb0a4da1f9baf431ec66f` | 6 | Verify stale price edits and surface OpenAPI contract gaps |
| [#76](https://github.com/KaririCode-PHP/examples/pull/76) | `6f9877d7f78a1a6b81d36570742bbfad24a38bd8` | 6 | Journal: Two editors changed one price. Who wins? |
| [#77](https://github.com/KaririCode-PHP/examples/pull/77) | `6f8bcf0a02fb99b19a8cdbe4a3b13d42b3ca5e10` | 7 | Verify overlapping price decisions with an atomic version predicate |
| [#78](https://github.com/KaririCode-PHP/examples/pull/78) | `e65048562ed6e315fcaf736fa9e65569e2c15573` | 7 | J12: Verify late cache fills after a product withdrawal |
| [#79](https://github.com/KaririCode-PHP/examples/pull/79) | `8dc473cea886d2468d8adc6bf66aed6cd66b7fcf` | 7 | J20: Preserve every cent in a proportional refund |
| [#80](https://github.com/KaririCode-PHP/examples/pull/80) | `99fcb8c86f22583fb02bdb641fe223c52cd9b6f3` | 7 | J18: Confirm a saved address without reading a lagging replica |
| [#81](https://github.com/KaririCode-PHP/examples/pull/81) | `2195d5a44c1ab20a6267f064b7960527187cd168` | 7 | J13: Batch GraphQL shipment lookups without changing the order history |
| [#82](https://github.com/KaririCode-PHP/examples/pull/82) | `7660e042e376ba2c1e394719c91242725e9e5ab6` | 7 | J14: Stream a monthly statement without publishing partial output |
| [#83](https://github.com/KaririCode-PHP/examples/pull/83) | `e7f156467984a424734acd1b736961e244a89fbc` | 7 | J15: Migrate two real OpenAPI imports without rewriting unrelated text |
| [#84](https://github.com/KaririCode-PHP/examples/pull/84) | `47844cfc4804ecec45693d30d47caa0aa9a02c7f` | 7 | J17: Trace refund retries without leaking worker context |

Validation starts from the CLI-candidate and catalog contract tree (#75), adds the cumulative stock/settlement/catalog journey and price-race tree (#77), then the additive laboratories. The checkout teaching tests from #71 were combined with the tests for the newer journeys. Bilingual settlement source links now use canonical ordinary GitHub paths. The current cumulative candidate requires its own CI; the successful source workflows cannot substitute for it.

Out of scope: Queue changes from another thread, portal publication, release of a CLI candidate, declaring experimental labs as released Journal pages. The Observability mbstring correction remains independently reviewed in [observability#13](https://github.com/KaririCode-PHP/observability/pull/13).
