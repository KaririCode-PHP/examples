<?php

declare(strict_types=1);

foreach (glob(__DIR__ . '/operation-*/test.php') as $test) {
    (static function (string $file): void {
        require $file;
    })($test);
    echo basename(dirname($test)), " passed\n";
}
