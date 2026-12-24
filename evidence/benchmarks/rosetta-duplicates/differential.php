<?php
declare(strict_types=1);
require __DIR__.'/baseline.php';
require __DIR__.'/Candidate.php';
mt_srand(42);
$finder=new App\Crm\DuplicateFinder();
$cases=0;
$logical=0;
for ($trial=0;$trial<150;$trial++) {
    $names=[];
    $dictionary=[];
    for ($i=0;$i<20;$i++) {
        $length=mt_rand(1,72);
        $name='a';
        for ($j=1;$j<$length;$j++) $name.='ab cdef'[mt_rand(0,6)];
        $dictionary[]=$name;
    }
    $dictionary[]='aaaaaaaaaaaa'; $dictionary[]='aé'; $dictionary[]='aéa';
    for ($i=0;$i<50;$i++) $names[$i*3+1]=$dictionary[mt_rand(0,count($dictionary)-1)];
    // Low thresholds, exact high thresholds, and thresholds at actual scores.
    $score=App\Crm\DuplicateFinder::jaroWinkler($dictionary[0],$dictionary[1]);
    foreach ([0.0,0.5,0.9,0.93,1.0,$score,$score+1e-14] as $threshold) {
        $original=$finder->find($names,$threshold);
        foreach (['memo','bitset','optimized','indexed'] as $mode) {
            $result=(new Study\KaririCode\Candidate($mode))->find($names,$threshold);
            if ($original->compared!==$result->compared || $original->checksum!==$result->checksum || digest($original)!==digest($result)) {
                fwrite(STDERR, "Mismatch: {$trial} {$threshold} {$mode}\n");
                exit(1);
            }
            $cases++;
            $logical+=$result->compared;
        }
    }
}
echo json_encode(['differential_cases'=>$cases,'logical_pairs'=>$logical,'result'=>'PASS']),PHP_EOL;
