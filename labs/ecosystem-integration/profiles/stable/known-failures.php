<?php

declare(strict_types=1);

// What fails with the versions on Packagist, and the pull request that corrects it.
// bin/lab.php reports an entry that starts to pass, so remove it after the release.
$configurator = 'configurator 6.0.1 stores the dot-path defaults of Observability under the literal key: configurator #14';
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
    'a value of the wrong type stops the build and names its key',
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

if (PHP_VERSION_ID < 80500) {
    $known['every type loads next to the others'] = 'authenticator 7.1.1 declares callable where grpc 6 declares Closure, fatal on PHP 8.4: authenticator #15';
}

return $known;
