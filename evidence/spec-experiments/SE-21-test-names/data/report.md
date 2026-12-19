14,236 test methods in 58 repositories.

| Style | Tests | Share |
| --- | ---: | ---: |
| `testCamelCase` | 8,318 | 58.4% |
| `#[Test] camelCase` | 5,917 | 41.6% |
| `#[Test] snake_case` | 1 | 0.0% |

| Measure | Value | Threshold |
| --- | ---: | ---: |
| H21a largest style | 58.4% | ≤ 80% |
| H21a repositories mixing styles | 91% (53/58) | ≥ 25% |
| H21b names without an outcome | 16.0% (2,275/14,236) | ≥ 30% |

Repositories where a second style holds at least 5% of their tests: 14.

Words per test name: median 7, first quartile 6, third quartile 9.

Style per repository:

| Repository | Tests | Styles |
| --- | ---: | --- |
| async | 261 | `testCamelCase` 239, `#[Test] camelCase` 22 |
| async-primitives | 243 | `testCamelCase` 216, `#[Test] camelCase` 27 |
| authenticator | 579 | `testCamelCase` 577, `#[Test] camelCase` 2 |
| authorization | 89 | `#[Test] camelCase` 88, `testCamelCase` 1 |
| autoload | 5 | `testCamelCase` 5 |
| cache | 367 | `testCamelCase` 365, `#[Test] camelCase` 2 |
| circuit-breaker | 127 | `#[Test] camelCase` 126, `testCamelCase` 1 |
| class-discovery | 280 | `testCamelCase` 278, `#[Test] camelCase` 2 |
| cli | 132 | `testCamelCase` 130, `#[Test] camelCase` 2 |
| configurator | 412 | `testCamelCase` 383, `#[Test] camelCase` 29 |
| console | 295 | `testCamelCase` 293, `#[Test] camelCase` 2 |
| container | 98 | `testCamelCase` 98 |
| contract | 306 | `testCamelCase` 161, `#[Test] camelCase` 145 |
| data-structure | 182 | `testCamelCase` 182 |
| database | 144 | `testCamelCase` 142, `#[Test] camelCase` 2 |
| dataflow | 348 | `testCamelCase` 346, `#[Test] camelCase` 2 |
| dependency-injection | 174 | `testCamelCase` 172, `#[Test] camelCase` 2 |
| devkit | 1190 | `#[Test] camelCase` 1190 |
| dotenv | 341 | `testCamelCase` 219, `#[Test] camelCase` 122 |
| email | 177 | `#[Test] camelCase` 176, `testCamelCase` 1 |
| error-handling | 74 | `#[Test] camelCase` 73, `testCamelCase` 1 |
| event-dispatcher | 273 | `testCamelCase` 248, `#[Test] camelCase` 25 |
| eventloop | 153 | `testCamelCase` 127, `#[Test] camelCase` 26 |
| exception | 83 | `#[Test] camelCase` 82, `testCamelCase` 1 |
| framework | 194 | `#[Test] camelCase` 193, `testCamelCase` 1 |
| graphql | 213 | `#[Test] camelCase` 212, `testCamelCase` 1 |
| grpc | 116 | `#[Test] camelCase` 115, `testCamelCase` 1 |
| hateoas | 117 | `#[Test] camelCase` 116, `testCamelCase` 1 |
| http | 436 | `#[Test] camelCase` 244, `testCamelCase` 192 |
| i18n | 315 | `testCamelCase` 287, `#[Test] camelCase` 28 |
| logging | 292 | `testCamelCase` 263, `#[Test] camelCase` 29 |
| mapper | 138 | `#[Test] camelCase` 137, `testCamelCase` 1 |
| normalizer | 133 | `#[Test] camelCase` 132, `testCamelCase` 1 |
| nosql | 355 | `#[Test] camelCase` 354, `testCamelCase` 1 |
| notification | 73 | `#[Test] camelCase` 72, `testCamelCase` 1 |
| observability | 439 | `testCamelCase` 437, `#[Test] camelCase` 2 |
| openapi | 158 | `#[Test] camelCase` 157, `testCamelCase` 1 |
| orm | 425 | `testCamelCase` 423, `#[Test] camelCase` 2 |
| parser | 1625 | `testCamelCase` 1593, `#[Test] camelCase` 32 |
| processor-pipeline | 179 | `testCamelCase` 177, `#[Test] camelCase` 2 |
| property-inspector | 60 | `#[Test] camelCase` 44, `testCamelCase` 16 |
| query-filter | 108 | `#[Test] camelCase` 107, `testCamelCase` 1 |
| queue | 273 | `testCamelCase` 249, `#[Test] camelCase` 24 |
| rate-limiter | 139 | `testCamelCase` 137, `#[Test] camelCase` 2 |
| redis | 145 | `#[Test] camelCase` 145 |
| rest-api | 81 | `#[Test] camelCase` 79, `testCamelCase` 1, `#[Test] snake_case` 1 |
| router | 213 | `#[Test] camelCase` 212, `testCamelCase` 1 |
| runtime | 166 | `testCamelCase` 136, `#[Test] camelCase` 30 |
| sanitizer | 85 | `#[Test] camelCase` 84, `testCamelCase` 1 |
| serializer | 141 | `#[Test] camelCase` 140, `testCamelCase` 1 |
| service-client | 230 | `testCamelCase` 201, `#[Test] camelCase` 29 |
| sse | 68 | `#[Test] camelCase` 67, `testCamelCase` 1 |
| template | 218 | `#[Test] camelCase` 217, `testCamelCase` 1 |
| tenancy | 239 | `#[Test] camelCase` 238, `testCamelCase` 1 |
| transformer | 97 | `#[Test] camelCase` 96, `testCamelCase` 1 |
| validator | 114 | `#[Test] camelCase` 113, `testCamelCase` 1 |
| webhook | 166 | `#[Test] camelCase` 165, `testCamelCase` 1 |
| websocket | 152 | `#[Test] camelCase` 151, `testCamelCase` 1 |

Names without an outcome, an even sample:

`noZeroArgumentGettersSettersSerializersOrMagicMethods`, `testConstructorErrorsNameTheViolatedConstraint`, `testBuiltAndCachedConfigurationsAreSealed`, `testWriteToFile`, `testContainsKey`, `regexesAnchorTheEndWithBackslashZ`, `sectionMarkersAreSeventyTwoColumnsWide`, `classConstantsAreTyped`, `testMetricViewWildcardMatch`, `testExplicitLiteralCopyAndSeparationReuseBackingDomain`, `testEmptyExactClassRejected`, `publicMethodsAreNotAccessors`
