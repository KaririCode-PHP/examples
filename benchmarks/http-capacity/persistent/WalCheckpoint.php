<?php

declare(strict_types=1);

/** Benchmark-specific, opt-in policy for one SQLite writer and one local checkpoint process. */
final readonly class WalCheckpoint
{
    public const string MIN_SQLITE = '3.51.3';
    public const int HEARTBEAT_LIMIT_NS = 750_000_000;

    private function __construct(
        public string $database,
        public string $heartbeat,
        public string $token,
        public int $maxWalBytes,
    ) {}

    public static function config(): ?self
    {
        $mode = getenv('CAPACITY_WAL_MODE') ?: 'inline';
        if ($mode === 'inline') {
            return null;
        }
        if ($mode !== 'sidecar') {
            throw new RuntimeException('Unsupported CAPACITY_WAL_MODE.');
        }
        $db = getenv('CAPACITY_DB') ?: '';
        $heartbeat = getenv('CAPACITY_WAL_HEARTBEAT') ?: '';
        $token = getenv('CAPACITY_WAL_TOKEN') ?: '';
        $limit = filter_var(getenv('CAPACITY_WAL_LIMIT') ?: '33554432', FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 65536, 'max_range' => 268435456],
        ]);
        if (!str_starts_with($db, '/') || !is_file($db) || !str_starts_with($heartbeat, '/')
            || !is_dir(dirname($heartbeat)) || !preg_match('/^[a-f0-9]{32}$/D', $token) || $limit === false) {
            throw new RuntimeException('Sidecar needs a local seeded database and private heartbeat path, token and byte limit.');
        }
        return new self(realpath($db) ?: throw new RuntimeException('Cannot resolve SQLite file.'), $heartbeat, $token, $limit);
    }

    public static function sqliteSupported(string $version): bool
    {
        // Conservative floor. Distribution backports are not inferred from a version banner.
        return version_compare($version, self::MIN_SQLITE, '>=');
    }

    public static function writerConnection(): PDO
    {
        $config = self::config();
        return $config === null ? Catalog::connect(getenv('CAPACITY_DB') ?: '') : $config->connection(false);
    }

    public static function catalog(): Catalog
    {
        $config = self::config();
        return new Catalog($config === null ? null : $config->admitsWrite(...));
    }

    public function connection(bool $sidecar): PDO
    {
        $db = Catalog::connect($this->database);
        $version = (string) $db->query('SELECT sqlite_version()')->fetchColumn();
        if (!self::sqliteSupported($version)) {
            throw new RuntimeException('Concurrent WAL checkpointing requires SQLite ' . self::MIN_SQLITE . '+; got ' . $version);
        }
        if ($db->query('PRAGMA journal_mode')->fetchColumn() !== 'wal'
            || (int) $db->query('PRAGMA synchronous')->fetchColumn() !== 2) {
            throw new RuntimeException('Sidecar requires WAL and synchronous=FULL.');
        }
        $db->exec('PRAGMA wal_autocheckpoint=0');
        if ($sidecar) {
            // Reclamation must never wait on a pinned reader or an active writer.
            $db->exec('PRAGMA busy_timeout=0');
        }
        return $db;
    }

    public function admitsWrite(): bool
    {
        $raw = @file_get_contents($this->heartbeat, false, null, 0, 256);
        $s = $raw === false ? null : json_decode($raw, true);
        if (!is_array($s) || ($s['ready'] ?? null) !== true
            || ($s['token'] ?? null) !== $this->token || !is_int($s['ns'] ?? null)) {
            return false;
        }
        $age = hrtime(true) - $s['ns'];
        return $age >= 0 && $age <= self::HEARTBEAT_LIMIT_NS && $this->walBytes() < $this->maxWalBytes;
    }

    public function walBytes(): int
    {
        $path = $this->database . '-wal';
        clearstatcache(true, $path);
        if (!is_file($path)) {
            return 0;
        }
        // A file that vanished or became inaccessible after stat is not known safe for new writes.
        $size = @filesize($path);
        return $size === false ? PHP_INT_MAX : $size;
    }

    public function heartbeat(bool $ready): void
    {
        $temporary = $this->heartbeat . '.tmp';
        $data = json_encode(['ready' => $ready, 'token' => $this->token, 'ns' => hrtime(true)], JSON_THROW_ON_ERROR);
        if (file_put_contents($temporary, $data) !== strlen($data) || !rename($temporary, $this->heartbeat)) {
            throw new RuntimeException('Unable to publish checkpoint heartbeat.');
        }
    }
}
