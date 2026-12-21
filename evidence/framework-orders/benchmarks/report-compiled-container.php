<?php
declare(strict_types=1);
function median(array $v): float { sort($v,SORT_NUMERIC); $n=count($v); return ($v[intdiv($n,2)]+$v[intdiv($n-1,2)])/2; }
$lanes=['boot','first_dispatch','warm_dispatch'];
foreach ($lanes as $index=>$lane) {
    $scores=[];
    foreach(range(0,11) as $block) foreach(['dynamic','compiled'] as $arm) {
        $v=[];
        foreach(file(($argv[1] ?? "results")."/di-$block-$arm.csv",FILE_IGNORE_NEW_LINES) as $line) $v[]=(int)explode(',',$line)[$index+1];
        if(count($v)!==600) throw new RuntimeException('Incomplete run');
        sort($v,SORT_NUMERIC);
        $scores[$arm][$block]=$v[569]/1000;
    }
    $d=[];
    foreach($scores['dynamic'] as $i=>$value) $d[]=100*($scores['compiled'][$i]/$value-1);
    printf("%s P95 us dynamic=%.3f compiled=%.3f, paired=%+.2f%% (%d/12 lower)\n",$lane,median($scores['dynamic']),median($scores['compiled']),median($d),count(array_filter($d,static fn($v)=>$v<0)));
}
