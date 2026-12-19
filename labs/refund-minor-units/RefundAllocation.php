<?php

declare(strict_types=1);

use KaririCode\Validator\Core\ValidatorEngine;

final readonly class RefundAllocation
{
    private const int MAX_TOTAL = 1_000_000_000;

    public function __construct(private ValidatorEngine $validator = new ValidatorEngine()) {}

    public function minorUnits(string $amount): int
    {
        $result = $this->validator->validate(['amount' => $amount], ['amount' => ['required', 'decimal']]);
        if (!$result->isValid() || preg_match('/\A(0|[1-9][0-9]{0,7})(?:\.([0-9]{1,2}))?\z/', $amount, $parts) !== 1) {
            throw new InvalidArgumentException('Use a non-negative amount with at most two fractional digits, no exponent or grouping.');
        }
        $units = (int) $parts[1] * 100 + (int) str_pad($parts[2] ?? '', 2, '0');
        if ($units > self::MAX_TOTAL) {
            throw new InvalidArgumentException('The amount exceeds the lab limit.');
        }

        return $units;
    }

    /**
     * The weights are remaining refundable line amounts, not item quantities.
     *
     * @param array<string, int> $caps
     * @return array<string, array{floor:int,remainder:int,denominator:int}>
     */
    private function shares(int $refund, array $caps): array
    {
        if (PHP_INT_SIZE < 8 || count($caps) === 0 || count($caps) > 100) {
            throw new InvalidArgumentException('Use 64-bit PHP and 1 to 100 lines.');
        }
        $total = 0;
        foreach ($caps as $id => $cap) {
            if (!is_string($id) || preg_match('/\A[A-Z][A-Z0-9-]{0,31}\z/', $id) !== 1
                || !is_int($cap) || $cap < 0 || $cap > self::MAX_TOTAL - $total) {
                throw new InvalidArgumentException('Invalid line identifier, cap, or invoice total.');
            }
            $total += $cap;
        }
        if ($refund < 0 || $refund > $total) {
            throw new InvalidArgumentException('Refund must be between zero and the refundable total.');
        }
        $shares = [];
        foreach ($caps as $id => $cap) {
            $denominator = max(1, $total);
            $numerator = $refund * $cap;
            $shares[$id] = [
                'floor' => intdiv($numerator, $denominator),
                'remainder' => $numerator % $denominator,
                'denominator' => $denominator,
            ];
        }
        ksort($shares, SORT_STRING);

        return $shares;
    }

    /** @param array<string,int> $caps @return array<string,int> */
    public function allocate(int $refund, array $caps): array
    {
        $shares = $this->shares($refund, $caps);
        $allocated = array_column($shares, 'floor');
        $result = array_combine(array_keys($shares), $allocated);
        $remaining = $refund - array_sum($allocated);
        $ids = array_keys($shares);
        usort($ids, static fn (string $a, string $b): int =>
            ($shares[$b]['remainder'] <=> $shares[$a]['remainder']) ?: strcmp($a, $b));

        foreach (array_slice($ids, 0, $remaining) as $id) {
            ++$result[$id];
        }

        return $result;
    }

    /** Independent nearest-cent rounding, kept only as a control. @param array<string,int> $caps @return array<string,int> */
    public function independentlyRounded(int $refund, array $caps): array
    {
        return array_map(
            static fn (array $share): int => $share['floor'] + (int) (2 * $share['remainder'] >= $share['denominator']),
            $this->shares($refund, $caps),
        );
    }
}
