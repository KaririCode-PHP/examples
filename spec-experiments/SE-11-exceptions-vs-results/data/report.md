Instructions of one steady pass (10,000 validations per pass); per validation in brackets.

| Lane | PHP | plain | opcache | jit |
| --- | --- | ---: | ---: | ---: |
| `result-d1` | 8.4 | 14,045,930 (1,404.6) | 13,440,759 (1,344.1) | 10,436,056 (1,043.6) |
| `result-d10` | 8.4 | 42,980,930 (4,298.1) | 39,765,759 (3,976.6) | 25,606,039 (2,560.6) |
| `result-d50` | 8.4 | 171,580,930 (17,158.1) | 156,765,759 (15,676.6) | 93,176,039 (9,317.6) |
| `exception-d1` | 8.4 | 33,015,926 (3,301.6) | 31,935,820 (3,193.6) | 29,851,103 (2,985.1) |
| `exception-d10` | 8.4 | 108,775,926 (10,877.6) | 102,475,820 (10,247.6) | 88,926,103 (8,892.6) |
| `exception-d50` | 8.4 | 443,355,370 (44,335.5) | 413,829,708 (41,383.0) | 349,024,991 (34,902.5) |
| `exception-d1-ignore-args` | 8.4 | 25,915,926 (2,591.6) | 24,835,820 (2,483.6) | 22,751,103 (2,275.1) |
| `exception-d10-ignore-args` | 8.4 | 78,770,926 (7,877.1) | 72,470,820 (7,247.1) | 58,921,103 (5,892.1) |
| `exception-d50-ignore-args` | 8.4 | 311,550,370 (31,155.0) | 282,024,708 (28,202.5) | 217,219,991 (21,722.0) |

Instruction ratio, variant / reference (above 1: the variant costs more).

| Variant / reference | PHP | plain | opcache | jit |
| --- | --- | ---: | ---: | ---: |
| `exception-d1` / `result-d1` | 8.4 | 2.351 | 2.376 | 2.860 |
| `exception-d10` / `result-d10` | 8.4 | 2.531 | 2.577 | 3.473 |
| `exception-d50` / `result-d50` | 8.4 | 2.584 | 2.640 | 3.746 |
| `exception-d10-ignore-args` / `result-d10` | 8.4 | 1.833 | 1.822 | 2.301 |
| `exception-d50-ignore-args` / `result-d50` | 8.4 | 1.816 | 1.799 | 2.331 |
| `exception-d1-ignore-args` / `exception-d1` | 8.4 | 0.785 | 0.778 | 0.762 |
| `exception-d10-ignore-args` / `exception-d10` | 8.4 | 0.724 | 0.707 | 0.663 |
| `exception-d50-ignore-args` / `exception-d50` | 8.4 | 0.703 | 0.681 | 0.622 |
