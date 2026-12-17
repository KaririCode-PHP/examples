<?php

declare(strict_types=1);

/*
 * Runtime record of one measured run (PROTOCOL.md §2), the counterpart of Devkit's RuntimeRecord
 * (SPEC-015 §5.3). Prepended with auto_prepend_file; at shutdown it writes, to the file named by
 * SE_RECORD, the PHP version, whether OPcache and the JIT were on, the runs of the cycle collector
 * and whether an instrumenting extension was active. The harness refuses a run whose record
 * contradicts its mode.
 */

register_shutdown_function(static function (): void {
    $path = getenv('SE_RECORD');
    if ($path === false || $path === '') {
        return;
    }

    $status = function_exists('opcache_get_status') ? opcache_get_status(false) : false;
    $record = [
        'php' => PHP_VERSION,
        'opcache' => is_array($status) && ($status['opcache_enabled'] ?? false) === true,
        'jit' => is_array($status) && ($status['jit']['on'] ?? false) === true,
        'gc_runs' => gc_status()['runs'],
        'xdebug' => extension_loaded('xdebug'),
        'pcov' => extension_loaded('pcov') && (bool) ini_get('pcov.enabled'),
        'exception_ignore_args' => ini_get('zend.exception_ignore_args'),
    ];

    file_put_contents($path, json_encode($record, JSON_THROW_ON_ERROR));
});
