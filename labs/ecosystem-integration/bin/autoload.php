<?php

declare(strict_types=1);

// Each profile keeps its own vendor/. LAB_PROFILE is `stable` (the versions on
// Packagist) or `candidate` (the corrections in main that no release has yet).
$profile = getenv('LAB_PROFILE') ?: 'stable';

if (!in_array($profile, ['stable', 'candidate'], true)) {
    fwrite(STDERR, "LAB_PROFILE is stable or candidate.\n");
    exit(2);
}
$autoload = dirname(__DIR__) . "/profiles/{$profile}/vendor/autoload.php";

if (!is_file($autoload)) {
    fwrite(STDERR, "Install the profile first: composer install --working-dir=profiles/{$profile}\n");
    exit(2);
}

require_once $autoload;
