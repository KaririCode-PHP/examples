<?php

declare(strict_types=1);

// Runs the checks of one profile and prints a line for each.
//
//     LAB_PROFILE=candidate php bin/lab.php
//
// Exit code 0: every check passed, or failed as profiles/<profile>/known-failures.php
// says it does. A known failure that starts to pass is an error too, so the list
// shrinks with each release.

require_once __DIR__ . '/autoload.php';

putenv('RATE_LIMIT_SECRET=' . bin2hex(random_bytes(16)));
$profile = getenv('LAB_PROFILE') ?: 'stable';
$file = dirname(__DIR__) . "/profiles/{$profile}/known-failures.php";
/** @var array<string, string> $known check => why it fails */
$known = is_file($file) ? require $file : [];
$counts = ['passed' => 0, 'known' => 0, 'unexpected' => 0];

echo 'PHP ', PHP_VERSION, ', profile ', $profile, "\n";

foreach (['composition', 'failures', 'services', 'isolation', 'recipes'] as $group) {
    /** @var array<string, Closure(): string> $checks */
    $checks = require dirname(__DIR__) . "/checks/{$group}.php";

    foreach ($checks as $name => $check) {
        try {
            $detail = $check();
            $outcome = isset($known[$name]) ? 'unexpected' : 'passed';
            $line = isset($known[$name]) ? 'PASSES NOW, remove it from known-failures.php' : $detail;
        } catch (Throwable $failure) {
            $outcome = isset($known[$name]) ? 'known' : 'unexpected';
            $line = $known[$name] ?? $failure->getMessage();
        }
        ++$counts[$outcome];
        printf("%-10s %s (%s)\n", $outcome, $name, $line);
    }
}

printf("%d passed, %d known failures, %d unexpected\n", ...array_values($counts));
exit($counts['unexpected'] === 0 ? 0 : 1);
