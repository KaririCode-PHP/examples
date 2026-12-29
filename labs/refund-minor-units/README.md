# Who gets the last cent of a split refund?

An order has three equally refundable lines. The business approves a refund of 1.00. Rounding every third on its own produces 0.33 + 0.33 + 0.33 = **0.99**. Approve 1.01 instead and nearest-cent rounding independently yields **1.02**. What can the application change without changing the approved refund?

## Run from this directory

Requires 64-bit PHP 8.4+ with mbstring, and Composer 2.

```sh
composer install --no-interaction --no-plugins --no-scripts
composer test
```

| Authorized, cents | Independent rounding | Integer allocation by largest remainder |
| --- | --- | --- |
| 100 | 99 | A 34, B 33, C 33 = **100** |
| 101 | 102 | A 34, B 34, C 33 = **101** |

The baseline and corrected policy both use exact arithmetic. The baseline fails because its **rounding policy**, not floating-point representation, loses the relationship between lines.

## Where KaririCode ends and the business rule begins

[Validator 5.1.0](https://github.com/KaririCode-PHP/validator/tree/016b93bc41b220021ffbebdffd13e51ce6e12fa4) checks the numerical precision at the boundary using the public `decimal` rule. The example then explicitly narrows accepted input to non-negative decimal text with a dot and at most two digits after it. The general-purpose decimal rule is not a money parser: the app rejects exponent and grouping syntax, and converts digits to integer minor units without applying float arithmetic to the refund.

The [application policy](RefundAllocation.php) uses each line's remaining refundable amount as its proportional weight and its cap. It floors each share, then assigns one residual cent to the biggest fractional remainders. Ties go to the stable line identifier, not whichever array entry happened to arrive first. Reordering the same inputs cannot move the cent.

**Predict before running:** assign two cents to caps A=1, B=2 and C=3. After the floors, one cent remains. Should A get it because it sorts first, or should B get it because its fraction is larger?

## What the tests prove

The fixture checks both rounding directions, a non-tied fraction, an all-zero cart, invalid input and the largest permitted amount. It also enumerates **1,836** small-cart cases and checks all six input orders for each case. Every valid allocation conserves the total, stays within each cap and remains within the floor/ceiling of the exact proportional quota. See [sample output](observations-sample.jsonl).

The cap sum is bounded at 1,000,000,000 minor units so the product fits a signed 64-bit PHP integer. This policy applies to the example's single currency with two fractional digits. It does not define accounting, tax, settlement, provider rules, cross-currency behavior or statutory rounding. A deterministic recalculation is **not** a guarantee against paying twice: that requires a separate persisted identity and write contract. No money moves in this example.
