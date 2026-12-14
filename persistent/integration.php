<?php

declare(strict_types=1);

// Load both sides from clean, pinned source trees, ahead of Composer's locked classes.
require_once getcwd() . '/vendor/autoload.php';
$root = getenv('KC_SOURCE');
$http = str_ends_with($name, '_base') ? 'base' : 'http';
$loader = new Composer\Autoload\ClassLoader();
foreach (['Http'=>$http, 'Runtime'=>'runtime', 'Framework'=>'framework'] as $namespace => $path) {
    $loader->setPsr4("KaririCode\\$namespace\\", "$root/$path/src");
}
$loader->register(true);
foreach ([
    KaririCode\Http\Message\Stream::class => "$http/src/Message/Stream.php",
    KaririCode\Http\Message\MessageState::class => "$http/src/Message/MessageState.php",
    KaririCode\Framework\Http\HttpKernel::class => 'framework/src/Http/HttpKernel.php',
    KaririCode\Runtime\Http\HttpMessageFactory::class => 'runtime/src/Http/HttpMessageFactory.php',
] as $class => $path) {
    if ((new ReflectionClass($class))->getFileName() !== "$root/$path") {
        throw new RuntimeException("Unexpected source for $class");
    }
}
