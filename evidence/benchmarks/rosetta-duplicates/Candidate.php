<?php
declare(strict_types=1);

namespace Study\KaririCode;

use App\Crm\DuplicateFinder;
use App\Crm\DuplicateResult;

/** Experimental finder. The original ordered pair and score contract is retained. */
final class Candidate
{
    public int $evaluated = 0;
    public int $pruned = 0;
    public int $cacheHits = 0;

    public function __construct(private readonly string $mode = 'optimized') {}

    public function find(array $names, float $threshold): DuplicateResult
    {
        $blocks = [];
        foreach ($names as $id => $name) {
            $blocks[$name[0]][] = $id;
        }
        ksort($blocks, SORT_STRING);
        $result = new DuplicateResult(count($names));
        $this->evaluated = $this->pruned = $this->cacheHits = 0;
        foreach ($blocks as $ids) {
            $this->scanBlock($result, $names, $ids, $threshold);
        }
        return $result;
    }

    private function scanBlock(DuplicateResult $result, array $names, array $ids, float $threshold): void
    {
        $dictionary = [];
        $strings = $members = $metadata = $cache = [];
        foreach ($ids as $id) {
            $name = $names[$id];
            if (!isset($dictionary[$name])) {
                $index = count($strings);
                $dictionary[$name] = $index;
                $strings[] = $name;
                $metadata[] = self::metadata($name);
                $cache[] = [];
            }
            $members[] = $dictionary[$name];
        }

        if ($this->mode === 'indexed') {
            $this->scanIndex($result, $ids, $strings, $members, $metadata, $threshold);
            return;
        }

        $count = count($ids);
        for ($x = 0; $x < $count; $x++) {
            $a = $members[$x];
            $row = &$cache[$a];
            for ($y = $x + 1; $y < $count; $y++) {
                ++$result->compared;
                $b = $members[$y];
                if (isset($row[$b])) {
                    ++$this->cacheHits;
                    $score = $row[$b];
                } else {
                    $score = $this->score($strings[$a], $strings[$b], $metadata[$a], $metadata[$b], $threshold);
                    $row[$b] = $score;
                }
                if ($score >= $threshold) {
                    $result->add($ids[$x], $ids[$y], $score);
                }
            }
            unset($row);
        }
    }

    private function scanIndex(DuplicateResult $result, array $ids, array $strings, array $members, array $metadata, float $threshold): void
    {
        $positions = $adjacency = [];
        foreach ($members as $index => $member) {
            $positions[$member][] = $index;
        }
        foreach ($strings as $a => $name) {
            $first = $positions[$a][0];
            $row = [];
            foreach ($strings as $b => $other) {
                $last = $positions[$b][count($positions[$b]) - 1];
                if ($first >= $last) {
                    continue;
                }
                $score = $this->score($name, $other, $metadata[$a], $metadata[$b], $threshold);
                if ($score >= $threshold) {
                    $row[$b] = $score;
                }
            }
            $adjacency[$a] = $row;
        }
        $count = count($ids);
        $result->compared += intdiv($count * ($count - 1), 2);
        foreach ($members as $index => $member) {
            $matches = [];
            foreach ($adjacency[$member] as $b => $score) {
                foreach ($positions[$b] as $position) {
                    if ($position > $index) {
                        $matches[$position] = $score;
                    }
                }
            }
            ksort($matches, SORT_NUMERIC);
            foreach ($matches as $position => $score) {
                $result->add($ids[$index], $ids[$position], $score);
            }
        }
    }

    private static function metadata(string $name): array
    {
        $length = strlen($name);
        $masks = [];
        $counts = [];
        $sig = str_repeat("\0", 27 * 8);
        $eligible = $length > 0 && $length <= 62 && strspn($name, 'abcdefghijklmnopqrstuvwxyz ') === $length;
        if ($eligible) {
            for ($i = 0; $i < $length; $i++) {
                $char = $name[$i];
                $masks[$char] = ($masks[$char] ?? 0) | (1 << $i);
                $n = $counts[$char] ?? 0;
                $counts[$char] = $n + 1;
                if ($n >= 8) {
                    $eligible = false;
                    break;
                }
                $sig[($char === ' ' ? 26 : ord($char) - 97) * 8 + $n] = "\1";
            }
        }
        return [$length, $eligible ? $sig : null, $masks];
    }

    private function score(string $a, string $b, array $ma, array $mb, float $threshold): float
    {
        if ($this->mode === 'memo') {
            ++$this->evaluated;
            return DuplicateFinder::jaroWinkler($a, $b);
        }
        if ($ma[1] === null || $mb[1] === null) {
            ++$this->evaluated;
            return DuplicateFinder::jaroWinkler($a, $b);
        }
        if ($a === $b) {
            return 1.0;
        }
        $la = $ma[0]; $lb = $mb[0];
        $prefix = 0;
        while ($prefix < 4 && $prefix < $la && $prefix < $lb && $a[$prefix] === $b[$prefix]) {
            ++$prefix;
        }
        if ($this->mode === 'optimized' || $this->mode === 'indexed') {
            $overlap = substr_count($ma[1] & $mb[1], "\1");
            $upper = ($overlap / $la + $overlap / $lb + 1.0) / 3.0;
            $upper += $prefix * 0.1 * (1.0 - $upper);
            // Conservative slack protects comparisons on the threshold boundary.
            if ($upper + 1e-12 < $threshold) {
                ++$this->pruned;
                return -1.0;
            }
        }
        ++$this->evaluated;
        return self::bitScore($a, $b, $la, $lb, $mb[2], $prefix);
    }

    private static function bitScore(string $a, string $b, int $la, int $lb, array $positions, int $prefix): float
    {
        $range = max(intdiv(max($la, $lb), 2) - 1, 0);
        $matchedB = 0;
        $matchedA = '';
        $matches = 0;
        for ($i = 0; $i < $la; $i++) {
            $hi = min($i + $range + 1, $lb);
            $lo = max(0, $i - $range);
            $window = ((1 << $hi) - 1) ^ ((1 << $lo) - 1);
            $eligible = ($positions[$a[$i]] ?? 0) & $window & ~$matchedB;
            if ($eligible !== 0) {
                $matchedB |= $eligible & -$eligible;
                $matchedA .= $a[$i];
                ++$matches;
            }
        }
        if ($matches === 0) {
            return 0.0;
        }
        $transpositions = 0;
        $i = 0;
        for ($j = 0; $j < $lb; $j++) {
            if (($matchedB & (1 << $j)) !== 0) {
                if ($matchedA[$i] !== $b[$j]) {
                    ++$transpositions;
                }
                ++$i;
            }
        }
        $jaro = ($matches / $la + $matches / $lb + ($matches - $transpositions / 2) / $matches) / 3.0;
        return $jaro + $prefix * 0.1 * (1.0 - $jaro);
    }
}
