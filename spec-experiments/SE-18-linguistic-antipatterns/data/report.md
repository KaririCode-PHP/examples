| Detector | Examined | Findings | Prevalence | Reviewed | True positives | Precision |
| --- | ---: | ---: | ---: | ---: | ---: | ---: |
| L1 | 730 | 12 | 1.64% | 12 | 12 | 100% |
| L2 | 730 | 0 | 0.00% | 0 | 0 | – |
| L3 | 231 | 0 | 0.00% | 0 | 0 | – |
| L4 | 68 | 20 | 29.41% | 20 | 20 | 100% |
| L5 | 111 | 0 | 0.00% | 0 | 0 | – |
| L6 | 88 | 5 | 5.68% | 5 | 5 | 100% |
| L7 | 1,342 | 215 | 16.02% | 40 | 9 | 22% |

Setters with a declared return type: 68; fluent (returning their own class): 27.

Reviewed findings:

| Detector | Declaration | Type | Verdict | Reason |
| --- | --- | --- | --- | --- |
| L1 | `ExpressionBuilder::isNull` (database) | `string` | TP | question that returns SQL text; query-builder convention (Doctrine) |
| L1 | `ExpressionBuilder::isNotNull` (database) | `string` | TP | question that returns SQL text; query-builder convention (Doctrine) |
| L1 | `EnvironmentValidator::isInteger` (dotenv) | `self` | TP | question that adds a rule and returns the builder (phpdotenv convention) |
| L1 | `EnvironmentValidator::isBoolean` (dotenv) | `self` | TP | question that adds a rule and returns the builder (phpdotenv convention) |
| L1 | `EnvironmentValidator::isNumeric` (dotenv) | `self` | TP | question that adds a rule and returns the builder (phpdotenv convention) |
| L1 | `Sampler::shouldSample` (observability) | `KaririCode\Observability\Core\Sampling\SamplingResult` | TP | question that returns a sampling decision with attributes; OpenTelemetry name |
| L1 | `AlwaysOffSampler::shouldSample` (observability) | `KaririCode\Observability\Core\Sampling\SamplingResult` | TP | question that returns a sampling decision with attributes; OpenTelemetry name |
| L1 | `AlwaysOnSampler::shouldSample` (observability) | `KaririCode\Observability\Core\Sampling\SamplingResult` | TP | question that returns a sampling decision with attributes; OpenTelemetry name |
| L1 | `ParentBasedSampler::shouldSample` (observability) | `KaririCode\Observability\Core\Sampling\SamplingResult` | TP | question that returns a sampling decision with attributes; OpenTelemetry name |
| L1 | `TraceIdRatioSampler::shouldSample` (observability) | `KaririCode\Observability\Core\Sampling\SamplingResult` | TP | question that returns a sampling decision with attributes; OpenTelemetry name |
| L1 | `CompileTimeLinker::canEarlyBind` (parser) | `KaririCode\Parser\Semantic\Inheritance\InheritanceStatus` | TP | question that returns a three-way status enum |
| L1 | `CompileTimeLinker::canEarlyBindMethods` (parser) | `KaririCode\Parser\Semantic\Inheritance\InheritanceStatus` | TP | question that returns a three-way status enum |
| L4 | `Cache::setMultiple` (cache) | `bool` | TP | setter that returns a success flag; name and result from PSR-16 |
| L4 | `Cache::setMultiple` (cache) | `bool` | TP | setter that returns a success flag; name and result from PSR-16 |
| L4 | `TagAwareCache::setTagged` (cache) | `bool` | TP | setter that returns a success flag, modelled on PSR-16 |
| L4 | `LayeredCache::setMultiple` (cache) | `bool` | TP | setter that returns a success flag; name and result from PSR-16 |
| L4 | `ScopedCache::setMultiple` (cache) | `bool` | TP | setter that returns a success flag; name and result from PSR-16 |
| L4 | `TagAwareCache::setTagged` (cache) | `bool` | TP | setter that returns a success flag, modelled on PSR-16 |
| L4 | `TagAwareCache::setMultiple` (cache) | `bool` | TP | setter that returns a success flag; name and result from PSR-16 |
| L4 | `Psr16Bridge::setMultiple` (cache) | `bool` | TP | setter that returns a success flag; name and result from PSR-16 |
| L4 | `Platform::setTransactionIsolationSql` (database) | `string` | TP | reads as a setter, builds and returns SQL text |
| L4 | `MySqlPlatform::setTransactionIsolationSql` (database) | `string` | TP | reads as a setter, builds and returns SQL text |
| L4 | `PostgreSqlPlatform::setTransactionIsolationSql` (database) | `string` | TP | reads as a setter, builds and returns SQL text |
| L4 | `SqlitePlatform::setTransactionIsolationSql` (database) | `string` | TP | reads as a setter, builds and returns SQL text |
| L4 | `StringCommands::setNx` (nosql) | `bool` | TP | setter that returns a result; Redis command name |
| L4 | `StringCommands::setRange` (nosql) | `int` | TP | setter that returns a result; Redis command name |
| L4 | `RedisKeyValueClient::setNx` (nosql) | `bool` | TP | setter that returns a result; Redis command name |
| L4 | `RedisKeyValueClient::setRange` (nosql) | `int` | TP | setter that returns a result; Redis command name |
| L4 | `Inheritance::setAccessError` (parser) | `?string` | TP | reads as a setter, computes and returns a value |
| L4 | `UserClasses::setTypeError` (parser) | `?array` | TP | reads as a setter, computes and returns a value |
| L4 | `UserClasses::setType` (parser) | `?array` | TP | reads as a setter, computes and returns a value |
| L4 | `CacheTenantBridge::setMultiple` (tenancy) | `bool` | TP | setter that returns a success flag; name and result from PSR-16 |
| L6 | `RetryConfiguration::isRetriable` (async-primitives) | `Closure` | TP | boolean name on a property that holds a predicate closure |
| L6 | `RetryExecutor::isRetriable` (async-primitives) | `Closure` | TP | boolean name on a property that holds a predicate closure |
| L6 | `ObjectType::isTypeOf` (graphql) | `?Closure` | TP | boolean name on a property that holds a predicate closure |
| L6 | `ResourceLimits::isCancelled` (parser) | `?Closure` | TP | boolean name on a property that holds a predicate closure |
| L6 | `RetryMiddleware::isRetriable` (queue) | `?Closure` | TP | boolean name on a property that holds a predicate closure |
| L7 | `AuthenticationMetrics::attempts` (authenticator) | `int` | TP | bare plural holding a count |
| L7 | `ExpressionParser::placeholders` (parser) | `int` | TP | bare plural holding a count |
| L7 | `DocumentationRelationships::bytes` (devkit) | `string` | FP | a string holds many characters or bytes |
| L7 | `RetryMiddleware::maxAttempts` (event-dispatcher) | `int` | FP | quantity word (max, total, remaining) makes the plural a count |
| L7 | `WorkerRunner::maxIterations` (async-primitives) | `int` | FP | quantity word (max, total, remaining) makes the plural a count |
| L7 | `CsvSource::skipRows` (dataflow) | `int` | TP | bare plural holding a count of rows to skip |
| L7 | `MimeWriter::maxBytes` (email) | `int` | FP | quantity word (max, total, remaining) makes the plural a count |
| L7 | `AdapterStats::hits` (cache) | `int` | TP | bare plural holding a count |
| L7 | `RuntimeResult::uptimeSeconds` (runtime) | `float` | FP | plural is a unit of measure |
| L7 | `PoolStatistics::totalAcquisitions` (async-primitives) | `int` | FP | quantity word (max, total, remaining) makes the plural a count |
| L7 | `DocumentationMembers::bytes` (devkit) | `string` | FP | a string holds many characters or bytes |
| L7 | `PoolStatistics::healthCheckFailures` (async-primitives) | `int` | TP | bare plural holding a count |
| L7 | `TimeoutInterceptor::defaultTimeoutSeconds` (service-client) | `float` | FP | plural is a unit of measure |
| L7 | `RetryFailedException::attempts` (async-primitives) | `int` | TP | bare plural holding a count |
| L7 | `TrimProcessor::characters` (dotenv) | `string` | FP | a string holds many characters or bytes |
| L7 | `SpanLimits::maxAttributes` (observability) | `int` | FP | quantity word (max, total, remaining) makes the plural a count |
| L7 | `SentMessage::bytes` (email) | `int` | FP | plural is a unit of measure |
| L7 | `ExpositionWriter::openMetrics` (observability) | `bool` | TP | boolean flag named as a plural noun |
| L7 | `CacheRegion::maxItems` (orm) | `int` | FP | quantity word (max, total, remaining) makes the plural a count |
| L7 | `ThrottlePolicy::maxWaitSeconds` (dataflow) | `int` | FP | quantity word (max, total, remaining) makes the plural a count |
| L7 | `SpanLimits::maxLinks` (observability) | `int` | FP | quantity word (max, total, remaining) makes the plural a count |
| L7 | `FileScanner::maxFiles` (class-discovery) | `int` | FP | quantity word (max, total, remaining) makes the plural a count |
| L7 | `QueueConfiguration::workerDrainTimeoutSeconds` (queue) | `float` | FP | plural is a unit of measure |
| L7 | `ParserLimits::lineBytes` (redis) | `int` | FP | plural is a unit of measure |
| L7 | `RememberMePolicy::graceSeconds` (authenticator) | `int` | FP | plural is a unit of measure |
| L7 | `TransformerConfiguration::trackTransformations` (transformer) | `bool` | FP | verb phrase; the plural is its object, not the head |
| L7 | `StreamSink::directoryPermissions` (logging) | `?int` | FP | a permission mode is a set of bits |
| L7 | `TaskScheduler::descriptors` (async) | `int` | TP | bare plural holding the last number |
| L7 | `TransientFailureRetryPolicy::maxAttempts` (database) | `int` | FP | quantity word (max, total, remaining) makes the plural a count |
| L7 | `CallNotPermittedException::retryAfterSeconds` (contract) | `?int` | FP | plural is a unit of measure |
| L7 | `CircuitBreakerConfig::halfOpenMaxAttempts` (circuit-breaker) | `int` | FP | quantity word (max, total, remaining) makes the plural a count |
| L7 | `AdapterStats::memoryBytes` (cache) | `int` | FP | plural is a unit of measure |
| L7 | `SteadyPass::instructions` (devkit) | `int` | TP | bare plural holding a count |
| L7 | `CallGraphBuilder::remainingSites` (parser) | `int` | FP | quantity word (max, total, remaining) makes the plural a count |
| L7 | `RedisDriver::leaseSeconds` (queue) | `int` | FP | plural is a unit of measure |
| L7 | `ResourceLimits::maxSourceBytes` (parser) | `int` | FP | quantity word (max, total, remaining) makes the plural a count |
| L7 | `LockoutPolicy::maxLockSeconds` (authenticator) | `int` | FP | quantity word (max, total, remaining) makes the plural a count |
| L7 | `DiagnosticBag::maxNonErrors` (parser) | `int` | FP | quantity word (max, total, remaining) makes the plural a count |
| L7 | `ResourceExhausted::retryAfterSeconds` (contract) | `?int` | FP | plural is a unit of measure |
| L7 | `ServiceRequest::timeoutSeconds` (service-client) | `?float` | FP | plural is a unit of measure |
