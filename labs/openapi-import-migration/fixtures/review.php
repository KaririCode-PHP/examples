<?php

declare(strict_types=1);

use KaririCode\OpenApi\Model\{Info as ApiInfo, Contact};
use KaririCode\OpenApi\Writer\JsonWriter;

return static fn (string $class): object => new $class();
