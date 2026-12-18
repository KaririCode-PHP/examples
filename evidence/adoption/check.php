<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$guide = file_get_contents(__DIR__ . '/README.md');
if ($guide === false) {
    throw new RuntimeException('Cannot read the adoption guide.');
}
preg_match_all('/\]\(([^)]+)\)/', $guide, $links);
foreach ($links[1] as $link) {
    if (!str_starts_with($link, 'https://') && !is_file(__DIR__ . '/' . $link)) {
        throw new RuntimeException("Broken guide link: $link");
    }
}
foreach (['framework-orders/composer.lock', 'adoption/composer.lock'] as $path) {
    $digest = hash_file('sha256', "$root/$path");
    if ($digest === false || !str_contains($guide, $digest)) {
        throw new RuntimeException("Guide lock checksum mismatch: $path");
    }
}
preg_match_all('/```bash\R(.*?)```/s', $guide, $blocks);
if (count($blocks[1]) !== 4) {
    throw new RuntimeException('Expected checkout, application, library and DevKit blocks.');
}

$git = proc_open(['git', 'ls-files', '-z'], [1 => ['pipe', 'w']], $pipes, $root);
if (!is_resource($git)) {
    throw new RuntimeException('Cannot enumerate the tracked example inputs.');
}
$tracked = stream_get_contents($pipes[1]);
fclose($pipes[1]);
if (proc_close($git) !== 0 || $tracked === false || $tracked === '') {
    throw new RuntimeException('The adoption check needs a Git checkout.');
}
$testRoot = sys_get_temp_dir() . '/kariricode-adoption-' . bin2hex(random_bytes(8));
if (!mkdir($testRoot, 0700)) {
    throw new RuntimeException('Cannot create a disposable adoption workspace.');
}
try {
    foreach (explode("\0", $tracked) as $path) {
        $source = "$root/$path";
        if ($path === '' || !is_file($source) || is_link($source)) {
            continue;
        }
        $parent = dirname("$testRoot/$path");
        if (!is_dir($parent) && !mkdir($parent, 0700, true)) {
            throw new RuntimeException("Cannot stage guide input: $path");
        }
        if (!copy($source, "$testRoot/$path")) {
            throw new RuntimeException("Cannot copy guide input: $path");
        }
        chmod("$testRoot/$path", fileperms($source) & 0777);
    }
    foreach (array_slice($blocks[1], 1) as $commands) {
        $process = proc_open(['bash', '-eu', '-c', $commands], [0 => STDIN, 1 => STDOUT, 2 => STDERR], $pipes, $testRoot);
        if (!is_resource($process) || proc_close($process) !== 0) {
            throw new RuntimeException('A documented adoption command failed.');
        }
    }
} finally {
    $entries = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($testRoot, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST,
    );
    foreach ($entries as $entry) {
        if ($entry->isDir() && !$entry->isLink()) {
            rmdir($entry->getPathname());
        } else {
            unlink($entry->getPathname());
        }
    }
    rmdir($testRoot);
}
echo "Adoption commands passed in a disposable workspace.\n";
