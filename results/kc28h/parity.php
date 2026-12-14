<?php

declare(strict_types=1);

use KaririCode\Http\Message\Stream;

require $argv[1] . '/vendor/autoload.php';

mt_srand(2808);
$hash = hash_init('sha256');
$count = 0;
foreach (['', "a\0b", str_repeat('x', 65536), str_repeat('y', 65537)] as $input) {
    for ($trial = 0; $trial < 250; ++$trial) {
        $s = Stream::fromString($input);
        for ($step = 0; $step < 20; ++$step) {
            $value = match (mt_rand(0, 8)) {
                0 => $s->read(mt_rand(0, 8)),
                1 => $s->write("p\0q"),
                2 => $s->rewind(),
                3 => (string) $s,
                4 => $s->getContents(),
                5 => $s->getMetadata('uri'),
                6 => $s->seek(0, SEEK_END),
                7 => $s->seek(0),
                8 => $s->getSize(),
            };
            hash_update($hash, serialize([$value, $s->tell(), $s->eof(), $s->getSize()]));
            ++$count;
        }
        $fp = $s->detach();
        hash_update($hash, serialize([ftell($fp), feof($fp), stream_get_contents($fp)]));
        fclose($fp);
    }
}
echo $count, ' ', hash_final($hash), PHP_EOL;
