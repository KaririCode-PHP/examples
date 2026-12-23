<?php

declare(strict_types=1);

// The lines that the owner of an application adds to the files of kcli new, where
// make:flow says to add them. A line that is not found once stops the script.
//
//     php bin/wire-reservation.php <directory of the application>
const LINES = [
    'config/container.php' => [
        "use App\\Flow\\Subscribe\\SubscribeFlowProvider;\n" => ["use App\\Flow\\ReserveStock\\ReserveStockFlowProvider;\n", "use App\\Stock\\StockServiceProvider;\n"],
        "use KaririCode\\PropertyInspector\\Core\\ReflectionChangeApplier;\n" => ["use KaririCode\\Logging\\Integration\\LoggingConfigProvider;\n", ''],
        "        ->withDirectory(\$root . '/config/settings')\n" => ['', "        ->withProvider(new LoggingConfigProvider())\n"],
        'new SubscribeFlowProvider()' => ['', ', new StockServiceProvider(), new ReserveStockFlowProvider()'],
        "    )->boot();\n" => ['', "\n    StockServiceProvider::replaceIn(\$container);\n"],
    ],
    'config/routes.php' => [
        "use App\\Flow\\Subscribe\\SubscribeHttp;\n" => ["use App\\Flow\\ReserveStock\\ReserveStockHttp;\n", ''],
        "    ->post('/subscriptions', SubscribeHttp::class)" => ['', "\n    ->post('/reservations', ReserveStockHttp::class)"],
    ],
    'phpunit.xml.dist' => [
        "    <testsuites>\n" => [<<<'XML'
                <php>
                    <env name="LOG_LEVEL" value="emergency"/>
                    <env name="QUEUE_KEY" value="a-key-of-the-tests-of-32-bytes-ok"/>
                    <env name="STOCK_OPERATOR_KEY" value="crato-clerk-key"/>
                    <env name="STOCK_KEY_CRATO_CLERK" value="crato-clerk-key"/>
                    <env name="STOCK_KEY_CRATO_READER" value="crato-reader-key"/>
                    <env name="STOCK_KEY_EXU_CLERK" value="exu-clerk-key"/>
                </php>

            XML, ''],
    ],
    'config/commands.php' => [
        "use App\\Flow\\Subscribe\\SubscribeConsole;\n" => ["use App\\Flow\\ReserveStock\\EnqueueReservationCommand;\nuse App\\Flow\\ReserveStock\\ReserveStockConsole;\n", "use App\\Stock\\RelayOutboxCommand;\n"],
        "    SubscribeConsole::class,\n" => ['', "    ReserveStockConsole::class,\n    EnqueueReservationCommand::class,\n    RelayOutboxCommand::class,\n"],
    ],
];

foreach (LINES as $file => $lines) {
    $path = $argv[1] . '/' . $file;
    $text = (string) file_get_contents($path);

    foreach ($lines as $line => [$before, $after]) {
        if (substr_count($text, $line) !== 1) {
            fwrite(STDERR, "{$file} does not have this line once: {$line}\n");
            exit(1);
        }
        $text = str_replace($line, $before . $line . $after, $text);
    }

    file_put_contents($path, $text);
}
