<?php

declare(strict_types=1);

use KaririCode\Framework\Core\Http\HttpKernel;
use KaririCode\Http\Core\Emitter\SapiEmitter;
use KaririCode\Http\Core\Message\ServerRequest;

require dirname(__DIR__) . '/vendor/autoload.php';

/** @var HttpKernel $kernel */
$kernel = require dirname(__DIR__) . '/config/http.php';

new SapiEmitter()->emit($kernel->handle(ServerRequest::fromGlobals()));
