<?php

declare(strict_types=1);

/*
 * SE-23 workload: the same condition written in each of the ways that give it a name, and the same
 * membership or character-class test written as a chain of comparisons, a set lookup, a library call
 * or a method. Every variant of a group counts the same items.
 *
 *   orders (SE23_PROFILE=early|late): 100,000 orders; eligible when paid, at least 10,000, from Brazil
 *       or Portugal and not flagged. "early": 10% are paid, so the first test rejects 90% of the
 *       orders; "late": about 90% pass the first three tests.
 *   set: the country of each order is one of twelve, six of them Portuguese-speaking.
 *   ident: a text of PHP source; the identifier bytes of a lexer (parser Lexer/PhpLexer.php:534).
 *
 * Usage: php case.php <passes> <size> <variant>.
 */

namespace SpecExperiments\SE23;

use Closure;

require __DIR__ . '/../harness/workload.php';

enum Status
{
    case Paid;
    case Pending;
    case Refunded;
}

final readonly class Order
{
    public function __construct(
        public Status $status,
        public int $total,
        public string $country,
        public bool $flagged,
    ) {
    }
}

final class Data
{
    private const array LUSOPHONE = ['BR', 'PT'];
    private const array ELSEWHERE = ['US', 'DE', 'FR', 'JP'];
    private const array TWELVE = ['BR', 'US', 'PT', 'DE', 'AO', 'FR', 'MZ', 'JP', 'CV', 'CN', 'ST', 'IN'];
    private const string SOURCE = "    public function confirmOrder(Order \$order, int \$attempt = 3): Result\n    {\n"
        . "        // Confirma o pedido e registra a ação no razão.\n"
        . "        if (\$order->total >= 10_000 && \$order->status === Status::Paid) {\n"
        . "            return \$this->ledger->append(\$order->id, 'confirmação');\n        }\n\n"
        . "        return Result::failure(\"café #{\$attempt}\");\n    }\n";

    /** @var array<string, list<Order>> */
    private static array $orders = [];

    /** @return list<Order> */
    public static function orders(int $size, string $profile): array
    {
        return self::$orders[$profile . ':' . $size] ??= self::build($size, $profile);
    }

    public static function text(int $size): string
    {
        return substr(str_repeat(self::SOURCE, intdiv($size, strlen(self::SOURCE)) + 1), 0, $size);
    }

    /** @return list<Order> */
    private static function build(int $size, string $profile): array
    {
        [$paid, $large, $lusophone, $flagged] = match ($profile) {
            'early' => [0.10, 0.50, 0.50, 0.10],
            'late' => [0.97, 0.97, 0.96, 0.50],
            'set' => [1.0, 1.0, 0.5, 0.0],
            default => throw new \InvalidArgumentException('unknown profile: ' . $profile),
        };
        $state = 20261217;
        $next = static function () use (&$state): float {
            $state = ($state * 1103515245 + 12345) & 0x7FFFFFFF;

            return $state / 0x80000000;
        };
        $orders = [];
        for ($i = 0; $i < $size; ++$i) {
            $status = $next() < $paid ? Status::Paid : ($next() < 0.5 ? Status::Pending : Status::Refunded);
            $total = $next() < $large ? 10_000 + (int) ($next() * 90_000) : 100 + (int) ($next() * 9_800);
            $country = $profile === 'set'
                ? self::TWELVE[(int) ($next() * 12)]
                : ($next() < $lusophone ? self::LUSOPHONE[(int) ($next() * 2)] : self::ELSEWHERE[(int) ($next() * 4)]);
            $orders[] = new Order($status, $total, $country, $next() < $flagged);
        }

        return $orders;
    }
}

interface Specification
{
    public function isSatisfiedBy(Order $order): bool;
}

final readonly class AllOf implements Specification
{
    /** @var list<Specification> */
    private array $parts;

    public function __construct(Specification ...$parts)
    {
        $this->parts = array_values($parts);
    }

    public function isSatisfiedBy(Order $order): bool
    {
        foreach ($this->parts as $part) {
            if (! $part->isSatisfiedBy($order)) {
                return false;
            }
        }

        return true;
    }
}

final readonly class AnyOf implements Specification
{
    /** @var list<Specification> */
    private array $parts;

    public function __construct(Specification ...$parts)
    {
        $this->parts = array_values($parts);
    }

    public function isSatisfiedBy(Order $order): bool
    {
        foreach ($this->parts as $part) {
            if ($part->isSatisfiedBy($order)) {
                return true;
            }
        }

        return false;
    }
}

final readonly class Not implements Specification
{
    public function __construct(private Specification $inner)
    {
    }

    public function isSatisfiedBy(Order $order): bool
    {
        return ! $this->inner->isSatisfiedBy($order);
    }
}

final readonly class IsPaid implements Specification
{
    public function isSatisfiedBy(Order $order): bool
    {
        return $order->status === Status::Paid;
    }
}

final readonly class MinimumTotal implements Specification
{
    public function __construct(private int $minimum)
    {
    }

    public function isSatisfiedBy(Order $order): bool
    {
        return $order->total >= $this->minimum;
    }
}

final readonly class CountryIs implements Specification
{
    public function __construct(private string $country)
    {
    }

    public function isSatisfiedBy(Order $order): bool
    {
        return $order->country === $this->country;
    }
}

final readonly class IsFlagged implements Specification
{
    public function isSatisfiedBy(Order $order): bool
    {
        return $order->flagged;
    }
}

final class Eligibility
{
    private const array LUSOPHONE = ['BR' => true, 'PT' => true];

    private readonly Specification $rule;

    public function __construct()
    {
        $this->rule = new AllOf(new IsPaid(), new MinimumTotal(10_000), new AnyOf(new CountryIs('BR'), new CountryIs('PT')), new Not(new IsFlagged()));
    }

    /** @param list<Order> $orders */
    public function inline(array $orders): int
    {
        $count = 0;
        foreach ($orders as $order) {
            if ($order->status === Status::Paid && $order->total >= 10_000
                && ($order->country === 'BR' || $order->country === 'PT') && ! $order->flagged) {
                ++$count;
            }
        }

        return $count;
    }

    /** @param list<Order> $orders */
    public function oneVariable(array $orders): int
    {
        $count = 0;
        foreach ($orders as $order) {
            $isEligible = $order->status === Status::Paid && $order->total >= 10_000
                && ($order->country === 'BR' || $order->country === 'PT') && ! $order->flagged;
            if ($isEligible) {
                ++$count;
            }
        }

        return $count;
    }

    /** @param list<Order> $orders */
    public function explainingVariables(array $orders): int
    {
        $count = 0;
        foreach ($orders as $order) {
            $isPaid = $order->status === Status::Paid;
            $isLarge = $order->total >= 10_000;
            $isLusophone = $order->country === 'BR' || $order->country === 'PT';
            $isTrusted = ! $order->flagged;
            if ($isPaid && $isLarge && $isLusophone && $isTrusted) {
                ++$count;
            }
        }

        return $count;
    }

    /** @param list<Order> $orders */
    public function guards(array $orders): int
    {
        $count = 0;
        foreach ($orders as $order) {
            if ($order->status !== Status::Paid) {
                continue;
            }
            if ($order->total < 10_000) {
                continue;
            }
            if ($order->country !== 'BR' && $order->country !== 'PT') {
                continue;
            }
            if ($order->flagged) {
                continue;
            }
            ++$count;
        }

        return $count;
    }

    /** @param list<Order> $orders */
    public function predicateMethod(array $orders): int
    {
        $count = 0;
        foreach ($orders as $order) {
            if ($this->isEligible($order)) {
                ++$count;
            }
        }

        return $count;
    }

    /** @param list<Order> $orders */
    public function closure(array $orders): int
    {
        $isEligible = static fn(Order $order): bool => $order->status === Status::Paid && $order->total >= 10_000
                && ($order->country === 'BR' || $order->country === 'PT') && ! $order->flagged;
        $count = 0;
        foreach ($orders as $order) {
            if ($isEligible($order)) {
                ++$count;
            }
        }

        return $count;
    }

    /** @param list<Order> $orders */
    public function specification(array $orders): int
    {
        $rule = $this->rule;
        $count = 0;
        foreach ($orders as $order) {
            if ($rule->isSatisfiedBy($order)) {
                ++$count;
            }
        }

        return $count;
    }

    /** @param list<Order> $orders */
    public function issetSet(array $orders): int
    {
        $count = 0;
        foreach ($orders as $order) {
            if ($order->status === Status::Paid && $order->total >= 10_000
                && isset(self::LUSOPHONE[$order->country]) && ! $order->flagged) {
                ++$count;
            }
        }

        return $count;
    }

    /** @param list<Order> $orders */
    public function inArray(array $orders): int
    {
        $count = 0;
        foreach ($orders as $order) {
            if ($order->status === Status::Paid && $order->total >= 10_000
                && \in_array($order->country, ['BR', 'PT'], true) && ! $order->flagged) {
                ++$count;
            }
        }

        return $count;
    }

    private function isEligible(Order $order): bool
    {
        return $order->status === Status::Paid && $order->total >= 10_000
                && ($order->country === 'BR' || $order->country === 'PT') && ! $order->flagged;
    }
}

final class Membership
{
    private const array PORTUGUESE_SPEAKING = ['BR' => true, 'PT' => true, 'AO' => true, 'MZ' => true, 'CV' => true, 'ST' => true];

    /** @param list<Order> $orders */
    public function chain(array $orders): int
    {
        $count = 0;
        foreach ($orders as $order) {
            $country = $order->country;
            if ($country === 'BR' || $country === 'PT' || $country === 'AO' || $country === 'MZ' || $country === 'CV' || $country === 'ST') {
                ++$count;
            }
        }

        return $count;
    }

    /** @param list<Order> $orders */
    public function set(array $orders): int
    {
        $count = 0;
        foreach ($orders as $order) {
            $country = $order->country;
            if (isset(self::PORTUGUESE_SPEAKING[$country])) {
                ++$count;
            }
        }

        return $count;
    }

    /** @param list<Order> $orders */
    public function inArray(array $orders): int
    {
        $count = 0;
        foreach ($orders as $order) {
            $country = $order->country;
            if (\in_array($country, ['BR', 'PT', 'AO', 'MZ', 'CV', 'ST'], true)) {
                ++$count;
            }
        }

        return $count;
    }

    /** @param list<Order> $orders */
    public function match(array $orders): int
    {
        $count = 0;
        foreach ($orders as $order) {
            $country = $order->country;
            if (match ($country) {
                'BR', 'PT', 'AO', 'MZ', 'CV', 'ST' => true,
                default => false,
            }) {
                ++$count;
            }
        }

        return $count;
    }
}

final class IdentifierBytes
{
    private const array IDENTIFIER_BYTE = [
        'a' => true, 'b' => true, 'c' => true, 'd' => true, 'e' => true, 'f' => true, 'g' => true, 'h' => true,
        'i' => true, 'j' => true, 'k' => true, 'l' => true, 'm' => true, 'n' => true, 'o' => true, 'p' => true,
        'q' => true, 'r' => true, 's' => true, 't' => true, 'u' => true, 'v' => true, 'w' => true, 'x' => true,
        'y' => true, 'z' => true, 'A' => true, 'B' => true, 'C' => true, 'D' => true, 'E' => true, 'F' => true,
        'G' => true, 'H' => true, 'I' => true, 'J' => true, 'K' => true, 'L' => true, 'M' => true, 'N' => true,
        'O' => true, 'P' => true, 'Q' => true, 'R' => true, 'S' => true, 'T' => true, 'U' => true, 'V' => true,
        'W' => true, 'X' => true, 'Y' => true, 'Z' => true, '0' => true, '1' => true, '2' => true, '3' => true,
        '4' => true, '5' => true, '6' => true, '7' => true, '8' => true, '9' => true, '_' => true, "\x80" => true,
        "\x81" => true, "\x82" => true, "\x83" => true, "\x84" => true, "\x85" => true, "\x86" => true, "\x87" => true, "\x88" => true,
        "\x89" => true, "\x8a" => true, "\x8b" => true, "\x8c" => true, "\x8d" => true, "\x8e" => true, "\x8f" => true, "\x90" => true,
        "\x91" => true, "\x92" => true, "\x93" => true, "\x94" => true, "\x95" => true, "\x96" => true, "\x97" => true, "\x98" => true,
        "\x99" => true, "\x9a" => true, "\x9b" => true, "\x9c" => true, "\x9d" => true, "\x9e" => true, "\x9f" => true, "\xa0" => true,
        "\xa1" => true, "\xa2" => true, "\xa3" => true, "\xa4" => true, "\xa5" => true, "\xa6" => true, "\xa7" => true, "\xa8" => true,
        "\xa9" => true, "\xaa" => true, "\xab" => true, "\xac" => true, "\xad" => true, "\xae" => true, "\xaf" => true, "\xb0" => true,
        "\xb1" => true, "\xb2" => true, "\xb3" => true, "\xb4" => true, "\xb5" => true, "\xb6" => true, "\xb7" => true, "\xb8" => true,
        "\xb9" => true, "\xba" => true, "\xbb" => true, "\xbc" => true, "\xbd" => true, "\xbe" => true, "\xbf" => true, "\xc0" => true,
        "\xc1" => true, "\xc2" => true, "\xc3" => true, "\xc4" => true, "\xc5" => true, "\xc6" => true, "\xc7" => true, "\xc8" => true,
        "\xc9" => true, "\xca" => true, "\xcb" => true, "\xcc" => true, "\xcd" => true, "\xce" => true, "\xcf" => true, "\xd0" => true,
        "\xd1" => true, "\xd2" => true, "\xd3" => true, "\xd4" => true, "\xd5" => true, "\xd6" => true, "\xd7" => true, "\xd8" => true,
        "\xd9" => true, "\xda" => true, "\xdb" => true, "\xdc" => true, "\xdd" => true, "\xde" => true, "\xdf" => true, "\xe0" => true,
        "\xe1" => true, "\xe2" => true, "\xe3" => true, "\xe4" => true, "\xe5" => true, "\xe6" => true, "\xe7" => true, "\xe8" => true,
        "\xe9" => true, "\xea" => true, "\xeb" => true, "\xec" => true, "\xed" => true, "\xee" => true, "\xef" => true, "\xf0" => true,
        "\xf1" => true, "\xf2" => true, "\xf3" => true, "\xf4" => true, "\xf5" => true, "\xf6" => true, "\xf7" => true, "\xf8" => true,
        "\xf9" => true, "\xfa" => true, "\xfb" => true, "\xfc" => true, "\xfd" => true, "\xfe" => true, "\xff" => true,
    ];
    private const string IDENTIFIER_MASK = 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789_'
        . "\x80\x81\x82\x83\x84\x85\x86\x87\x88\x89\x8a\x8b\x8c\x8d\x8e\x8f"
        . "\x90\x91\x92\x93\x94\x95\x96\x97\x98\x99\x9a\x9b\x9c\x9d\x9e\x9f"
        . "\xa0\xa1\xa2\xa3\xa4\xa5\xa6\xa7\xa8\xa9\xaa\xab\xac\xad\xae\xaf"
        . "\xb0\xb1\xb2\xb3\xb4\xb5\xb6\xb7\xb8\xb9\xba\xbb\xbc\xbd\xbe\xbf"
        . "\xc0\xc1\xc2\xc3\xc4\xc5\xc6\xc7\xc8\xc9\xca\xcb\xcc\xcd\xce\xcf"
        . "\xd0\xd1\xd2\xd3\xd4\xd5\xd6\xd7\xd8\xd9\xda\xdb\xdc\xdd\xde\xdf"
        . "\xe0\xe1\xe2\xe3\xe4\xe5\xe6\xe7\xe8\xe9\xea\xeb\xec\xed\xee\xef"
        . "\xf0\xf1\xf2\xf3\xf4\xf5\xf6\xf7\xf8\xf9\xfa\xfb\xfc\xfd\xfe\xff";

    public function inline(string $text): int
    {
        $count = 0;
        $length = strlen($text);
        for ($i = 0; $i < $length; ++$i) {
            $c = $text[$i];
            if ($c === '_' || ($c >= 'a' && $c <= 'z') || ($c >= 'A' && $c <= 'Z') || ($c >= '0' && $c <= '9') || $c >= "\x80") {
                ++$count;
            }
        }

        return $count;
    }

    public function method(string $text): int
    {
        $count = 0;
        $length = strlen($text);
        for ($i = 0; $i < $length; ++$i) {
            if (self::isIdentifierByte($text[$i])) {
                ++$count;
            }
        }

        return $count;
    }

    public function table(string $text): int
    {
        $count = 0;
        $length = strlen($text);
        for ($i = 0; $i < $length; ++$i) {
            if (isset(self::IDENTIFIER_BYTE[$text[$i]])) {
                ++$count;
            }
        }

        return $count;
    }

    public function ctype(string $text): int
    {
        $count = 0;
        $length = strlen($text);
        for ($i = 0; $i < $length; ++$i) {
            $c = $text[$i];
            if (\ctype_alnum($c) || $c === '_' || $c >= "\x80") {
                ++$count;
            }
        }

        return $count;
    }

    public function runs(string $text): int
    {
        $count = 0;
        $length = strlen($text);
        $i = 0;
        while ($i < $length) {
            $i += \strcspn($text, self::IDENTIFIER_MASK, $i);
            $run = \strspn($text, self::IDENTIFIER_MASK, $i);
            $count += $run;
            $i += $run;
        }

        return $count;
    }

    private static function isIdentifierByte(string $c): bool
    {
        return $c === '_' || ($c >= 'a' && $c <= 'z') || ($c >= 'A' && $c <= 'Z') || ($c >= '0' && $c <= '9') || $c >= "\x80";
    }
}

$profile = (string) getenv('SE23_PROFILE');
$eligibility = new Eligibility();
$membership = new Membership();
$identifiers = new IdentifierBytes();
$orders = static fn(int $size): array => Data::orders($size, $profile);
$countries = static fn(int $size): array => Data::orders($size, 'set');
$text = null;
$source = static function (int $size) use (&$text): string {
    return $text ??= Data::text($size);
};

se_run([
    'inline' => static fn(int $size): int => $eligibility->inline($orders($size)),
    'one-variable' => static fn(int $size): int => $eligibility->oneVariable($orders($size)),
    'explaining-variables' => static fn(int $size): int => $eligibility->explainingVariables($orders($size)),
    'guards' => static fn(int $size): int => $eligibility->guards($orders($size)),
    'predicate-method' => static fn(int $size): int => $eligibility->predicateMethod($orders($size)),
    'closure' => static fn(int $size): int => $eligibility->closure($orders($size)),
    'specification' => static fn(int $size): int => $eligibility->specification($orders($size)),
    'isset-set' => static fn(int $size): int => $eligibility->issetSet($orders($size)),
    'in-array' => static fn(int $size): int => $eligibility->inArray($orders($size)),
    'chain6' => static fn(int $size): int => $membership->chain($countries($size)),
    'isset6' => static fn(int $size): int => $membership->set($countries($size)),
    'in-array6' => static fn(int $size): int => $membership->inArray($countries($size)),
    'match6' => static fn(int $size): int => $membership->match($countries($size)),
    'ident-inline' => static fn(int $size): int => $identifiers->inline($source($size)),
    'ident-method' => static fn(int $size): int => $identifiers->method($source($size)),
    'ident-table' => static fn(int $size): int => $identifiers->table($source($size)),
    'ident-ctype' => static fn(int $size): int => $identifiers->ctype($source($size)),
    'ident-runs' => static fn(int $size): int => $identifiers->runs($source($size)),
]);
