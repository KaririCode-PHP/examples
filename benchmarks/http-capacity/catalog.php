<?php

declare(strict_types=1);

final class Catalog
{
    public const int PRODUCTS = 10000;
    public const int STOCK = 1000000;
    public const int MAX_RESERVATION_BODY = 4096;
    public function __construct(private readonly ?Closure $admitWrite = null, private readonly ?Closure $offloadWrite = null) {}


    public static function connect(string $path): PDO
    {
        if ($path === '' || !is_file($path)) {
            throw new RuntimeException('Set CAPACITY_DB to an initialized file.');
        }
        $db = new PDO('sqlite:' . $path, options: [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $db->exec('PRAGMA busy_timeout=5000; PRAGMA synchronous=FULL; PRAGMA foreign_keys=ON');
        return $db;
    }

    public static function seed(string $path): void
    {
        if ($path === '' || !($file = @fopen($path, 'x'))) {
            throw new RuntimeException('Seed requires a new database path.');
        }
        fclose($file);
        $db = self::connect($path);
        $db->exec('PRAGMA journal_mode=WAL;
            CREATE TABLE products (id INTEGER PRIMARY KEY, price_cents INTEGER NOT NULL, stock INTEGER NOT NULL CHECK(stock >= 0));
            CREATE TABLE reservations (key TEXT PRIMARY KEY, product_id INTEGER NOT NULL REFERENCES products(id), qty INTEGER NOT NULL CHECK(qty > 0));');
        $db->beginTransaction();
        $stmt = $db->prepare('INSERT INTO products VALUES (?, ?, ?)');
        for ($id = 1; $id <= self::PRODUCTS; ++$id) {
            $stmt->execute([$id, 1000 + $id, self::STOCK]);
        }
        $db->commit();
        $db->exec('PRAGMA wal_checkpoint(TRUNCATE)');
    }

    /** @return array{int, array} */
    public function respond(PDO $db, string $method, string $uri, string $key, string $body): array
    {
        $path = parse_url($uri, PHP_URL_PATH);
        if ($method === 'GET' && $path === '/health') {
            $db->query('SELECT 1');
            return [200, ['ok' => true]];
        }
        if ($method === 'GET' && $path === '/products') {
            parse_str((string) parse_url($uri, PHP_URL_QUERY), $query);
            $after = filter_var($query['after'] ?? 0, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => self::PRODUCTS]]);
            if ($after === false) {
                return [400, ['error' => 'invalid_cursor']];
            }
            $stmt = $db->prepare('SELECT * FROM products WHERE id > ? ORDER BY id LIMIT 20');
            $stmt->bindValue(1, $after, PDO::PARAM_INT);
            $stmt->execute();
            return [200, ['items' => $stmt->fetchAll(PDO::FETCH_ASSOC)]];
        }
        if ($method === 'GET' && is_string($path) && preg_match('~^/products/([1-9][0-9]{0,8})$~D', $path, $m)) {
            $stmt = $db->prepare('SELECT * FROM products WHERE id = ?');
            $stmt->execute([(int) $m[1]]);
            $item = $stmt->fetch(PDO::FETCH_ASSOC);
            return $item ? [200, $item] : [404, ['error' => 'not_found']];
        }
        if ($method === 'POST' && $path === '/reservations') {
            if (strlen($body) > self::MAX_RESERVATION_BODY) {
                return [400, ['error' => 'invalid_request']];
            }
            if ($this->offloadWrite !== null) {
                return ($this->offloadWrite)($key, $body);
            }
            return $this->reserve($db, $key, $body);
        }
        return [404, ['error' => 'not_found']];
    }

    private function reserve(PDO $db, string $key, string $body): array
    {
        $input = json_decode($body, true);
        $id = $input['product_id'] ?? null;
        $qty = $input['qty'] ?? null;
        if (!preg_match('/^[a-zA-Z0-9_-]{1,80}$/D', $key) || !is_int($id) || $id < 1 || $id > self::PRODUCTS
            || !is_int($qty) || $qty < 1 || $qty > 10) {
            return [400, ['error' => 'invalid_request']];
        }
        if ($this->admitWrite !== null && !($this->admitWrite)()) {
            return [503, ['error' => 'storage_temporarily_unavailable']];
        }
        $db->exec('BEGIN IMMEDIATE');
        try {
            $find = $db->prepare('SELECT product_id, qty FROM reservations WHERE key = ?');
            $find->execute([$key]);
            $prior = $find->fetch(PDO::FETCH_ASSOC);
            $find->closeCursor();
            $result = ['key' => $key, 'product_id' => $id, 'qty' => $qty];
            if ($prior) {
                $db->exec('COMMIT');
                return $prior['product_id'] === $id && $prior['qty'] === $qty
                    ? [200, $result] : [409, ['error' => 'idempotency_conflict']];
            }
            $update = $db->prepare('UPDATE products SET stock = stock - ? WHERE id = ? AND stock >= ?');
            $update->execute([$qty, $id, $qty]);
            if ($update->rowCount() !== 1) {
                $db->exec('ROLLBACK');
                return [409, ['error' => 'insufficient_stock']];
            }
            $db->prepare('INSERT INTO reservations VALUES (?, ?, ?)')->execute([$key, $id, $qty]);
            $db->exec('COMMIT');
            return [201, $result];
        } catch (Throwable $e) {
            $db->exec('ROLLBACK');
            throw $e;
        }
    }
}
