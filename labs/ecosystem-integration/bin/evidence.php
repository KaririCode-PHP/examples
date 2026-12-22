<?php

declare(strict_types=1);

// Ties the logs of build/evidence to what produced them: the revision of the lab, the
// commit of every package each profile installs and the digests of the images.

$root = dirname(__DIR__);
$packages = [];

foreach (['stable', 'candidate'] as $profile) {
    $lock = json_decode((string) file_get_contents("{$root}/profiles/{$profile}/composer.lock"), true, flags: JSON_THROW_ON_ERROR);

    foreach ($lock['packages'] as $package) {
        if (str_starts_with($package['name'], 'kariricode/')) {
            $packages[$profile][$package['name']] = $package['version'] . '@' . $package['source']['reference'];
        }
    }
}
preg_match_all('/([\w.\/-]+:[\w.-]+@sha256:[0-9a-f]{64})/', file_get_contents($root . '/compose.yaml') . file_get_contents($root . '/Dockerfile'), $images);
$runs = [];

foreach (glob($root . '/build/evidence/*.log') ?: [] as $log) {
    $text = trim((string) file_get_contents($log));
    $runs[basename($log, '.log')] = ['sha256' => hash('sha256', $text), 'result' => substr((string) strrchr("\n" . $text, "\n"), 1)];
}
echo json_encode(['lab' => getenv('LAB_REVISION'), 'date' => gmdate(DATE_ATOM), 'packages' => $packages, 'images' => array_values(array_unique($images[1])), 'runs' => $runs], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR), "\n";
