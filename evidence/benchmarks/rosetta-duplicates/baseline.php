<?php
declare(strict_types=1);
require __DIR__.'/upstream/apps/php/app/Crm/DuplicateResult.php';
require __DIR__.'/upstream/apps/php/app/Crm/DuplicateFinder.php';
require __DIR__.'/Dataset.php';
function digest(App\Crm\DuplicateResult $result): string {
    $a=(array)$result;
    $ids=$a["\0App\\Crm\\DuplicateResult\0contactIds"];
    $dups=$a["\0App\\Crm\\DuplicateResult\0duplicateIds"];
    $scores=$a["\0App\\Crm\\DuplicateResult\0scores"];
    $ctx=hash_init('sha256');
    foreach($scores as $i=>$score) hash_update($ctx,pack('NN', $ids[$i],$dups[$i]).pack('E',$score));
    return hash_final($ctx);
}
function measure(string $mode, callable $find, array $names): array {
    memory_reset_peak_usage(); $start=hrtime(true); $result=$find($names,0.93); $seconds=(hrtime(true)-$start)/1e9; $peak=memory_get_peak_usage(true);
    return ['mode'=>$mode,'seconds'=>$seconds,'peak_mib'=>$peak/1048576,'contacts'=>$result->contacts,'pairs'=>$result->compared,'matches'=>$result->duplicates(),'checksum'=>$result->checksum,'score_digest'=>digest($result)];
}
if (realpath($_SERVER['SCRIPT_FILENAME'])===__FILE__) {
    $names=(new Dataset())->names((int)($argv[1]??20000));
    echo json_encode(measure('original PHP',(new App\Crm\DuplicateFinder())->find(...),$names)), PHP_EOL;
    file_put_contents(__DIR__.'/names.txt',implode("\n",$names)."\n");
}
