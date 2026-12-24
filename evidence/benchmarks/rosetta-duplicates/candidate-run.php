<?php
declare(strict_types=1);
require __DIR__.'/baseline.php';
require __DIR__.'/Candidate.php';
$names=(new Dataset())->names((int)($argv[2]??20000));
$mode=$argv[1]??'optimized';
$candidate=new Study\KaririCode\Candidate($mode);
$r=measure($mode,$candidate->find(...),$names);
$r+=['evaluated'=>$candidate->evaluated,'pruned'=>$candidate->pruned,'cache_hits'=>$candidate->cacheHits];
echo json_encode($r),PHP_EOL;
