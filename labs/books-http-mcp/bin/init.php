<?php

declare(strict_types=1);

use BooksLab\Database;

require dirname(__DIR__) . '/vendor/autoload.php';

is_dir(dirname(__DIR__) . '/var') || mkdir(dirname(__DIR__) . '/var');
Database::create(Database::connect());
echo "The tables are ready.\n";
