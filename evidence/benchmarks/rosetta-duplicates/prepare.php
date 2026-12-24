<?php
declare(strict_types=1);
// Derive the two upstream adapters from the pinned source without redistributing it.
$source = file_get_contents(__DIR__.'/upstream/apps/php/database/seeders/ContactSeeder.php');
$start = strpos($source, '    private const FIRST_NAMES');
$end = strpos($source, '    public function run');
$methods = strpos($source, '    private function name(): string');
if ($start === false || $end === false || $methods === false) {
    fwrite(STDERR, "Unexpected upstream PHP source\n");
    exit(1);
}
$dataset = "<?php\ndeclare(strict_types=1);\nfinal class Dataset {\n"
    . substr($source, $start, $end - $start)
    . '    public function names(int $count): array { $names=[]; for ($i=1;$i<=$count;$i++) {$names[$i]=$this->name();} return $names; }'."\n"
    . substr($source, $methods);
file_put_contents(__DIR__.'/Dataset.php', $dataset);
require __DIR__.'/Dataset.php';
file_put_contents(__DIR__.'/names.txt', implode("\n", (new Dataset())->names(20000))."\n");
$source = file_get_contents(__DIR__.'/upstream/apps/go/crm/duplicates.go');
$start = strpos($source, '// Contact is');
$end = strpos($source, '// Store writes');
if ($start === false || $end === false) {
    fwrite(STDERR, "Unexpected upstream Go source\n");
    exit(1);
}
$template = file_get_contents(__DIR__.'/go-template.txt');
file_put_contents(__DIR__.'/go-bench.go', str_replace('/* UPSTREAM_COMPUTE */', substr($source, $start, $end - $start), $template));
$source = file_get_contents(__DIR__.'/upstream/apps/rust/src/crm/mod.rs');
$start = strpos($source, '/// Two contacts');
$end = strpos($source, '/// Store the pairs');
if ($start === false || $end === false) {
    fwrite(STDERR, "Unexpected upstream Rust source\n");
    exit(1);
}
$body = str_replace(['laravel::Result<Found>', 'laravel::Error::msg(format!("contact {id} has an empty normalized name"))'], ['Result<Found, String>', 'format!("contact {id} has an empty normalized name")'], substr($source, $start, $end - $start));
$template = file_get_contents(__DIR__.'/rust-template.txt');
file_put_contents(__DIR__.'/rust-bench.rs', str_replace('/* UPSTREAM_COMPUTE */', $body, $template));
