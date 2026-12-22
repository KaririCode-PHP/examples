<?php

declare(strict_types=1);

// Uses one server without pause while bin/lab stops it and starts it again. Prints `up`
// after the first answer, `down` after a typed failure and `back` after the next answer.
//
//     php bin/outage.php redis

use EcosystemLab\LabApplication;
use EcosystemLab\LabConfiguration;
use KaririCode\Cache\Cache;
use KaririCode\Cache\Configuration\RedisConnection;
use KaririCode\Cache\Core\Adapter\RedisAdapter;
use KaririCode\Contract\Exception\ExceptionInterface;
use KaririCode\NoSql\Core\Document\MongoDocumentClient;
use KaririCode\NoSql\Core\Driver\Document\MongoDbConnection;
use KaririCode\NoSql\ValueObject\DocumentConnectionParams;
use KaririCode\ORM\Contract\DatabaseConnection;

require_once __DIR__ . '/autoload.php';

putenv('RATE_LIMIT_SECRET=' . bin2hex(random_bytes(16)));
$server = $argv[1] ?? '';
$database = static fn(string $variable): Closure => static function () use ($variable): mixed {
    $config = LabConfiguration::build(['database' => ['dsn' => (string) getenv($variable), 'username' => 'lab', 'password' => 'lab']]);

    return LabApplication::boot($config)->get(DatabaseConnection::class)->fetchAll('SELECT 1 AS n');
};
$use = match ($server) {
    'postgres', 'mysql', 'mariadb' => $database('LAB_' . strtoupper($server) . '_DSN'),
    'redis' => static fn(): bool => new Cache(new RedisAdapter(new RedisConnection(host: 'redis', timeout: 1.0), 'lab:outage:'))->set('key', 'value', 5),
    'mongo' => static fn(): int => new MongoDocumentClient(new MongoDbConnection(new DocumentConnectionParams(database: 'lab', hosts: ['mongo:27017'], replicaSet: 'lab', serverSelectionTimeout: 1.0)))->countDocuments('outage'),
    default => exit(2),
};
$expected = ['up', 'down', 'back'];
$start = hrtime(true);

while ($expected !== [] && hrtime(true) - $start < 120e9) {
    try {
        $use() === false && throw new UnexpectedValueException('The operation answered false.');
        $line = $expected[0] === 'down' ? null : array_shift($expected);
    } catch (Throwable $failure) {
        $typed = $failure instanceof ExceptionInterface;
        $line = $expected[0] === 'down' ? array_shift($expected) . ' ' . $failure::class . ($typed ? '' : ' (NOT a KaririCode exception)') : null;

        if ($line !== null && !$typed) {
            echo $line, "\n";
            exit(1);
        }
    }

    if ($line !== null) {
        printf("%s after %.1f s\n", $line, (hrtime(true) - $start) / 1e9);
    }
    usleep(100_000);
}
exit($expected === [] ? 0 : 1);
