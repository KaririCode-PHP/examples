<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$topics = array_keys(require $root . '/flows.php');
foreach ($topics as $topic) {
    $demo = "$root/demo/$topic.php";
    $article = file_get_contents("$root/articles/$topic.md");
    if (!preg_match('/\x60{3}php\n(.*?)\x60{3}/s', $article, $code)
        || $code[1] !== file_get_contents($demo)) {
        throw new RuntimeException("Source drift in $topic");
    }
    $process = proc_open([PHP_BINARY, $demo], [1=>['pipe', 'w']], $pipes);
    $actual = stream_get_contents($pipes[1]);
    fclose($pipes[1]);
    if (proc_close($process) !== 0 || !preg_match('/\x60{3}text\n(.*?)\x60{3}/s', $article, $expected)
        || $expected[1] !== $actual) {
        throw new RuntimeException("Output drift in $topic");
    }
}

foreach ([...glob("$root/articles/*.md"), "$root/README.md", "$root/../README.md",
    ...glob("$root/../*-example/README.md")] as $file) {
    preg_match_all('/\]\(([^)]+)\)/', file_get_contents($file), $links);
    foreach ($links[1] as $link) {
        if (str_starts_with($link, '#') || str_contains($link, '://')) {
            continue;
        }
        if (!file_exists(dirname($file) . '/' . explode('#', $link)[0])) {
            throw new RuntimeException("Broken path in $file: $link");
        }
    }
}
echo "Article code, output and local paths passed\n";
