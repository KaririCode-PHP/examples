<?php

declare(strict_types=1);

require __DIR__ . '/catalog.php';

[, $mode, $path] = $argv + [1 => '', 2 => ''];
if ($mode === 'seed') {
    Catalog::seed($path);
    exit(0);
}
if ($mode === 'audit') {
    $db = Catalog::connect($path);
    $count = (int) $db->query('SELECT count(*) FROM products')->fetchColumn();
    $violations = (int) $db->query('SELECT count(*) FROM products AS p LEFT JOIN (
        SELECT product_id, sum(qty) AS reserved FROM reservations GROUP BY product_id
    ) AS r ON r.product_id = p.id WHERE stock <> ' . Catalog::STOCK . ' - coalesce(reserved, 0)')->fetchColumn();
    $foreign = $db->query('PRAGMA foreign_key_check')->fetchAll();
    printf("products=%d inconsistencies=%d orphan_rows=%d reservations=%d\n", $count, $violations, count($foreign),
        $db->query('SELECT count(*) FROM reservations')->fetchColumn());
    exit($count === Catalog::PRODUCTS && $violations === 0 && !$foreign ? 0 : 1);
}
fwrite(STDERR, "Usage: php fixture.php seed|audit DATABASE\n");
exit(2);
