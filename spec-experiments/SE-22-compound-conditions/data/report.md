13,901 conditions in the `src/` of 57 repositories; 0 files did not parse.

| Context | Conditions | Compound (2+ operands) |
| --- | ---: | ---: |
| `if` | 8,121 | 2,297 (28.3%) |
| `ternary` | 3,843 | 434 (11.3%) |
| `match-true` | 1,325 | 141 (10.6%) |
| `elseif` | 227 | 74 (32.6%) |
| `while` | 219 | 53 (24.2%) |
| `for` | 148 | 9 (6.1%) |
| `do` | 18 | 2 (11.1%) |

| Operands | Conditions | Share | Cumulative from the top |
| ---: | ---: | ---: | ---: |
| 1 | 10,891 | 78.35% | 100.00% |
| 2 | 2,313 | 16.64% | 21.65% |
| 3 | 521 | 3.75% | 5.01% |
| 4 | 128 | 0.92% | 1.27% |
| 5 | 29 | 0.21% | 0.35% |
| 6+ | 19 | 0.14% | 0.14% |

**H22a** (compound ≥ 15%): 21.65% (3,010/13,901; 95% CI 20.98%–22.35%).

**H22b** (hard ≥ 3%): 2.19% (304/13,901; 95% CI 1.96%–2.44%).

| Criterion | Conditions | Only this criterion |
| --- | ---: | ---: |
| 4+ operands | 176 | 106 |
| mixes `&&` with `||` | 177 | 113 |
| negates a group | 25 | 15 |

**H22c** (methods holding a hard condition that are within both budgets ≥ 80%): 98.32% (292/297; 95% CI 96.12%–99.28%).
Methods with a hard condition: 297; joined with SE-16: 297; above the cyclomatic budget: 5; above the cognitive budget: 4.
Repositories whose commit differs from SE-16's: none.

For comparison, all methods of SE-16 within both budgets: 99.84% (15,219/15,244; 95% CI 99.76%–99.89%).

What the two budgets charge for one condition: cyclomatic complexity adds one per operator, cognitive complexity one per run of like operators.

| Conditions | Median operators (cyclomatic +) | Median runs (cognitive +) | Max operators | Max runs |
| --- | ---: | ---: | ---: | ---: |
| compound (3,010) | 1 | 1 | 7 | 7 |
| hard (304) | 3 | 2 | 7 | 7 |
| 4+ operands, one operator (106) | 3 | 1 | 7 | 1 |

Negations and other shapes (descriptive).

| Shape | All conditions | Compound conditions | Hard conditions |
| --- | ---: | ---: | ---: |
| at least one `!` | 2,065 (14.9%) | 989 (32.9%) | 138 (45.4%) |
| two or more `!` | 299 (2.2%) | 299 (9.9%) | 61 (20.1%) |
| a negation inside a negation | 0 (0.0%) | 0 (0.0%) | 0 (0.0%) |
| a negated group `!(…)` | 25 (0.2%) | 25 (0.8%) | 25 (8.2%) |
| a `!==` or `!=` | 2,565 (18.5%) | 1,018 (33.8%) | 129 (42.4%) |
| an operand that calls something | 5,775 (41.5%) | 1,984 (65.9%) | 217 (71.4%) |
| an assignment inside | 45 (0.3%) | 10 (0.3%) | 1 (0.3%) |
| written over two or more lines | 77 (0.6%) | 75 (2.5%) | 45 (14.8%) |
| runs once per loop iteration | 2,836 (20.4%) | 671 (22.3%) | 76 (25.0%) |

Membership chains (one subject compared with literals, joined by `||`, or `!==` joined by `&&`): 120 with two or more tests, 8 with three or more, in 4 repositories; 4 of those run in a loop.

Where compound expressions are (descriptive).

| Position | 2 operands | 3 operands | 4+ operands | All |
| --- | ---: | ---: | ---: | ---: |
| condition | 2,313 | 521 | 176 | 3,010 |
| named-return | 300 | 120 | 80 | 500 |
| named-variable | 92 | 19 | 12 | 123 |
| other | 56 | 11 | 1 | 68 |
| argument | 29 | 1 | 6 | 36 |
| named-property | 15 | 4 | 0 | 19 |
| control-flow | 6 | 0 | 0 | 6 |

Compound expressions with three or more operands that already carry a name (a `bool` method's return, a variable, a property): 24.71% (235/951; 95% CI 22.07%–27.55%).

Logic as control flow (`$ready || throw …;` as a statement): 6 in 2 repositories.

| Repository | Hard conditions | Conditions | Share |
| --- | ---: | ---: | ---: |
| parser | 104 | 4,275 | 2.4% |
| devkit | 62 | 1,674 | 3.7% |
| nosql | 14 | 329 | 4.3% |
| configurator | 10 | 282 | 3.5% |
| template | 10 | 531 | 1.9% |
| i18n | 8 | 222 | 3.6% |
| authenticator | 7 | 309 | 2.3% |
| email | 6 | 99 | 6.1% |
| mapper | 6 | 127 | 4.7% |
| dataflow | 5 | 405 | 1.2% |

Hard conditions that run once per loop iteration: 25.00% (76/304; 95% CI 20.46%–30.16%); of all conditions: 20.40% (2,836/13,901; 95% CI 19.74%–21.08%).

