<?php

declare(strict_types=1);

use KaririCode\Cli\Integration\CliServiceProvider;
use KaririCode\Console\Input\ArgvInput;
use KaririCode\Console\Output\ConsoleOutput;

if (PHP_SAPI !== 'cli' || !getenv('KCLI_ROOT')) {
    exit(1);
}
require getenv('KCLI_ROOT') . '/vendor/autoload.php';

exit(CliServiceProvider::buildApplication(require __DIR__ . '/kariri.inspect.php')->dispatch(
    new ArgvInput(), new ConsoleOutput(),
));
