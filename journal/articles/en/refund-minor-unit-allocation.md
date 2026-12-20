## Who gets the last cent of a split refund?

An order has three equally refundable lines, and the business approves a refund of 1.00. Rounding every third on its own produces 0.33 + 0.33 + 0.33 = **0.99**; approving 1.01 instead produces **1.02**. The rule: the lines must add up to exactly the approved refund, and no line may receive more than its refundable amount.

## Round each share, or allocate the cents?

Rounding each share to the nearest cent is the familiar rule, and on a single line it is exactly right. Predict who should receive a cent that is left after the floors: split two cents across caps A=1, B=2 and C=3. After flooring, one cent remains. Should A get it because it sorts first, or B because its fraction is larger?

## Run the lab

Use 64-bit PHP 8.4+, Composer 2, curl and tar.

```sh
(
  set -eu
  revision=8dc473cea886d2468d8adc6bf66aed6cd66b7fcf
  work=$(mktemp -d)
  curl -fL "https://codeload.github.com/KaririCode-PHP/examples/tar.gz/$revision" -o "$work/examples.tar.gz"
  mkdir "$work/examples"
  tar -xzf "$work/examples.tar.gz" -C "$work/examples" --strip-components=1
  cd "$work/examples/labs/refund-minor-units"
  composer install --no-interaction --no-plugins --no-scripts
  composer test
)
```

Compare the output with the [sample run](https://github.com/KaririCode-PHP/examples/blob/8dc473cea886d2468d8adc6bf66aed6cd66b7fcf/labs/refund-minor-units/observations-sample.jsonl):

| Approved, in cents | Independent rounding | Integer allocation by largest remainder |
| ---: | ---: | --- |
| 100 | 99 | A 34, B 33, C 33 = **100** |
| 101 | 102 | A 34, B 34, C 33 = **101** |

Both policies use exact integer arithmetic: the control fails because of its rounding policy, not floating point. The [verifier](https://github.com/KaririCode-PHP/examples/blob/8dc473cea886d2468d8adc6bf66aed6cd66b7fcf/labs/refund-minor-units/verify.php) also checks both rounding directions, the A=1, B=2, C=3 case, an all-zero cart, invalid input and the largest permitted amount. It enumerates 1,836 small-cart cases and checks each one in all six input orders. The [CI workflow](https://github.com/KaririCode-PHP/examples/blob/8dc473cea886d2468d8adc6bf66aed6cd66b7fcf/.github/workflows/refund-minor-units.yml) runs the same entry point.

## Where the cent is assigned

The control in the [application policy](https://github.com/KaririCode-PHP/examples/blob/8dc473cea886d2468d8adc6bf66aed6cd66b7fcf/labs/refund-minor-units/RefundAllocation.php) rounds each share on its own:

```php
static fn (array $share): int => $share['floor'] + (int) (2 * $share['remainder'] >= $share['denominator']),
```

The [same class](https://github.com/KaririCode-PHP/examples/blob/8dc473cea886d2468d8adc6bf66aed6cd66b7fcf/labs/refund-minor-units/RefundAllocation.php) floors every share and hands the remaining cents to the largest remainders, breaking ties by the line identifier:

```php
$remaining = $refund - array_sum($allocated);
$ids = array_keys($shares);
usort($ids, static fn (string $a, string $b): int =>
    ($shares[$b]['remainder'] <=> $shares[$a]['remainder']) ?: strcmp($a, $b));

foreach (array_slice($ids, 0, $remaining) as $id) {
    ++$result[$id];
}
```

[KaririCode Validator 4.2.0](https://github.com/KaririCode-PHP/validator/tree/88c1521ea191383b12e54bb95c96dbef010992a8) checks the precision of the input with its public `decimal` rule. The application then narrows the input to non-negative decimal text with a dot and at most two digits after it, rejects exponent and grouping syntax, and converts the digits to integer cents without float arithmetic. Each line's remaining refundable amount is both its weight and its cap, and because ties go to the stable identifier, reordering the same inputs cannot move the cent.

## Decide who gets the last cent

Every case passed. A refund of 100 cents became 34, 33 and 33, and 101 cents became 34, 34 and 33, where independent rounding gave 99 and 102. In the A=1, B=2, C=3 case, the remaining cent went to B, whose fraction is larger. All 1,836 small carts, in all six orders, conserved the total, stayed within each cap and within the floor and ceiling of the exact share. If a refund is split across lines, allocate integer cents by the largest remainder within each line's cap, with a stable tie-break. This covers one currency with two decimal places and a cap sum of up to 1,000,000,000 minor units; it does not define accounting, tax, settlement, provider or statutory rounding rules, and no money moves.

A second partial refund arrives for the same order a week later. Recalculating from the original lines could hand the same cent out twice. What would you persist from the first allocation before computing the second? A deterministic recalculation is not a guarantee against paying twice.
