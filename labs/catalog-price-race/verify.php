<?php

declare(strict_types=1);

const INITIAL_PRICE = 3990;
const INITIAL_VERSION = 1;
const PRICES = ['ana' => 4500, 'bruno' => 4900];

function requireCondition(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function connect(string $database): PDO
{
    return new PDO('sqlite:' . $database, options: [PDO::ATTR_TIMEOUT => 5]);
}

/** @return array{int, int} */
function readPrice(PDO $connection): array
{
    $statement = $connection->query('SELECT price, version FROM books WHERE id = 1');
    $row = $statement->fetch(PDO::FETCH_NUM);
    $statement->closeCursor();
    requireCondition(is_array($row) && is_int($row[0]) && is_int($row[1]), 'Missing fixture price or version.');

    return [$row[0], $row[1]];
}

function editor(string $database, string $policy, int $price): void
{
    $connection = connect($database);

    // Both editors cross this point before any writer receives permission to write.
    [$currentPrice, $version] = readPrice($connection);
    requireCondition([$currentPrice, $version] === [INITIAL_PRICE, INITIAL_VERSION], 'The editor did not see the original snapshot.');
    echo "ready $version\n";
    fflush(STDOUT);
    requireCondition(fgets(STDIN) === "write\n", 'Missing write command.');

    $sql = 'UPDATE books SET price = :price, version = version + 1 WHERE id = 1';
    $parameters = ['price' => $price];
    if ($policy === 'atomic_version_predicate') {
        $sql .= ' AND version = :expected_version';
        $parameters['expected_version'] = $version;
    }
    $update = $connection->prepare($sql);
    $update->execute($parameters);
    $written = $update->rowCount();
    requireCondition(in_array($written, [0, 1], true), 'Unexpected number of rows affected.');
    echo $written === 1 ? "applied\n" : "stale\n";
}

function readSignal(mixed $stream): string
{
    $line = fgets($stream);
    requireCondition(is_string($line), 'The editor stopped responding or timed out.');

    return trim($line);
}

/** @return array<string, mixed> */
function scenario(string $policy, string $schedule): array
{
    $database = tempnam(sys_get_temp_dir(), 'kc-price-');
    requireCondition(is_string($database), 'Could not allocate the fixture database.');
    $processes = [];
    $outcomes = [];
    try {
        $observer = connect($database);
        $observer->exec('CREATE TABLE books (id INTEGER PRIMARY KEY, price INTEGER NOT NULL, version INTEGER NOT NULL)');
        $seed = $observer->prepare('INSERT INTO books VALUES (1, ?, ?)');
        $seed->execute([INITIAL_PRICE, INITIAL_VERSION]);
        foreach (PRICES as $name => $price) {
            $ini = php_ini_loaded_file();
            $arguments = [PHP_BINARY, ...($ini ? ['-c', $ini] : []), __FILE__, 'editor', $database, $policy, (string) $price];
            $process = proc_open($arguments, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => STDERR], $pipes);
            requireCondition(is_resource($process), 'Could not start an editor.');
            $processes[$name] = [$process, ...$pipes];
            stream_set_timeout($pipes[1], 10);
        }
        foreach ($processes as [, , $stdout]) {
            requireCondition(readSignal($stdout) === 'ready 1', 'Both reads must finish before releasing either write.');
        }
        $order = $schedule === 'bruno_first' ? ['bruno', 'ana'] : ['ana', 'bruno'];
        foreach ($order as $name) {
            [, $stdin, $stdout] = $processes[$name];
            requireCondition(fwrite($stdin, "write\n") === 6, 'Could not release editor.');
            if ($schedule !== 'both_ready') {
                $outcomes[$name] = readSignal($stdout);
            }
        }
        if ($schedule === 'both_ready') {
            foreach ($processes as $name => [, , $stdout]) {
                $outcomes[$name] = readSignal($stdout);
            }
        }
        foreach ($processes as $name => [$process, $stdin, $stdout]) {
            fclose($stdin);
            fclose($stdout);
            $exit = proc_close($process);
            unset($processes[$name]);
            requireCondition($exit === 0, 'An editor process failed.');
        }
        [$price, $version] = readPrice($observer);
        $applied = array_keys($outcomes, 'applied', true);
        $rejected = array_keys($outcomes, 'stale', true);
        if ($policy === 'atomic_version_predicate') {
            requireCondition(count($applied) === 1 && count($rejected) === 1 && $version === 2, 'Exactly one editor must advance the version.');
            requireCondition($price === PRICES[$applied[0]], 'The rejected editor must not change the winner’s price.');
            requireCondition($schedule === 'both_ready' || $applied[0] === $order[0], 'The first scheduled writer must win.');
        } else {
            requireCondition(count($applied) === 2 && $version === 3, 'The control must commit both edits from the old snapshot.');
            requireCondition(in_array($price, PRICES, true), 'Unexpected persisted price.');
            requireCondition($schedule === 'both_ready' || $price === PRICES[$order[1]], 'The second write must overwrite the first.');
        }
        ksort($outcomes);

        return ['policy' => $policy, 'schedule' => $schedule, 'outcomes' => $outcomes, 'price' => $price, 'version' => $version];
    } finally {
        foreach ($processes as [$process, $stdin, $stdout]) {
            fclose($stdin);
            fclose($stdout);
            proc_terminate($process);
            proc_close($process);
        }
        unset($seed, $observer);
        unlink($database);
    }
}

if (($argv[1] ?? null) === 'editor') {
    editor($argv[2], $argv[3], (int) $argv[4]);

    exit(0);
}

requireCondition(PHP_VERSION_ID >= 80400 && in_array('sqlite', PDO::getAvailableDrivers(), true), 'Run with PHP 8.4+ and PDO SQLite.');
echo json_encode(['php' => PHP_VERSION, 'sqlite' => connect(':memory:')->query('SELECT sqlite_version()')->fetchColumn()], JSON_THROW_ON_ERROR) . PHP_EOL;
foreach (['read_then_unconditional_write', 'atomic_version_predicate'] as $policy) {
    foreach (['ana_first', 'bruno_first', 'both_ready'] as $schedule) {
        echo json_encode(scenario($policy, $schedule), JSON_THROW_ON_ERROR) . PHP_EOL;
    }
}
