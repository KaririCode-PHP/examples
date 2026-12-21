<?php

declare(strict_types=1);

// Loads the installed types from the given position on, one line each. A type that
// PHP refuses to declare is a fatal error: the shutdown function reports it, and
// checks/composition.php starts again after it.

use EcosystemLab\InstalledSources;

require_once dirname(__DIR__) . '/bin/autoload.php';

ini_set('display_errors', '0');
register_shutdown_function(static function (): void {
    $error = error_get_last();

    if ($error !== null && ($error['type'] & (E_ERROR | E_COMPILE_ERROR)) !== 0) {
        echo "failed\t", strtok($error['message'], "\n"), "\n";
    }
});

foreach (array_slice(array_keys(InstalledSources::types()), (int) ($argv[1] ?? 0)) as $type) {
    try {
        $loaded = class_exists($type) || interface_exists($type) || trait_exists($type);
        echo $loaded ? "loaded\t" : "failed\tno file declares it", "\n";
    } catch (Throwable $failure) {
        echo "failed\t", strtok($failure->getMessage(), "\n"), "\n";
    }
}
