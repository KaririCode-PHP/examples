<?php

declare(strict_types=1);

// What fails with the versions on Packagist: a part of the failure, and the pull request
// that corrects it. bin/lab.php reports an entry that starts to pass or that fails with
// another message, so remove it after the release.
$configurator = ["Missing required key: 'observability.logging.channel'", 'configurator 6.0.1 stores the dot-path defaults of Observability under the literal key: configurator #14'];
$known = array_fill_keys([
    'every ConfigProvider installed registers with the others and accepts its own defaults',
    'two owners of one namespace are refused',
    'configuration does not depend on the order of the providers',
    'no two providers bind the same identifier',
    'the application boots and every identifier resolves',
    'providers register in any order',
    'a required order that is broken fails and says what is missing',
    'one container boots one application, and a new one boots again',
    'an absent section keeps the defaults of its package',
    'null passes a required key: SPEC-CONFIGURATOR §4 asks only that it exists',
    'a value with the right type and no meaning stops the boot',
    'a collaborator of the wrong type never becomes a default',
    'a failed build leaves nothing behind',
    'a sealed configuration refuses changes',
    'booting opens no connection',
    'a job crosses the queue and reaches SQLite through the ORM connection',
    'a failed transaction leaves no row',
    'the cache on disk outlives the application that wrote it',
    'the templates use the cache the application bound',
    'the limiter admits its burst and then refuses',
    'the breaker opens at the configured threshold',
    'an event reaches the listener the configuration names',
    'the translator starts in the configured locale',
    'Observability writes through the application logger',
    'two fibers never see the tenant of each other',
    'a span started and ended inside a tenant keeps the tenant',
    'a request that throws leaves no tenant for the next one',
    'two applications of one process share nothing',
    'booting again and again does not grow the process',
], $configurator);

// Observability's missing keys fill the message before the key of the check is named.
$known['a value of the wrong type stops the build and names its key'] = ['queue.max_retries is named', $configurator[1]];
$known['no failure repeats the value it refused'] = ['The failure is the one of queue', $configurator[1]];
$known['the provider of Queue alone refuses a driver of the wrong type'] = ['QueueDriver: accepted.', 'queue 6.1.1 runs on MemoryDriver instead: queue #22'];
$known['the provider of Template alone refuses a logger of the wrong type'] = ['LoggerInterface: accepted.', 'template 5.1.1 builds the engine without it: template #11'];
$known['the provider of Observability alone refuses an unknown level'] = ['logging.level: accepted.', 'observability 6.1.1 logs at Debug instead: observability #19'];
$known['the console reads "false" as false and refuses a setting of another type'] = ['console.debug as text', 'console 6.1.1 casts with (bool): console #15'];
$known['the runtime reads its variables from the resolver of the application'] = ['KARIRICODE_MAX_REQUESTS', 'runtime 6.1.1 reads only the process environment: runtime #17'];
$known['class-discovery refuses an analyzer of the wrong type'] = ['DependencyAnalyzer: accepted.', 'class-discovery 3.2.1 builds a new analyzer instead: class-discovery #24'];

if (PHP_VERSION_ID < 80500) {
    $known['every type loads next to the others'] = ['GrpcAuthenticationInterceptor::intercept', 'authenticator 7.1.1 declares callable where grpc 6 declares Closure, fatal on PHP 8.4: authenticator #15'];
}

return $known;
