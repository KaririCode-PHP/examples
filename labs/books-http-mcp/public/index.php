<?php

declare(strict_types=1);

use BooksLab\Application;
use BooksLab\Database;
use KaririCode\Http\Core\Emitter\SapiEmitter;
use KaririCode\Http\Core\Message\ServerRequest;

require dirname(__DIR__) . '/vendor/autoload.php';

$application = Application::create(Database::connect(), require dirname(__DIR__) . '/config/clients.php');

new SapiEmitter()->emit($application->http->handle(ServerRequest::fromGlobals()));
