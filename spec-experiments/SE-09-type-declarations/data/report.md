Instructions of one steady pass (200,000 call or writes per pass); per call or write in brackets.

| Lane | PHP | plain | opcache | jit |
| --- | --- | ---: | ---: | ---: |
| `untyped-scalar` | 8.4 | 62,600,724 (313.0) | 52,800,586 (264.0) | 9,600,857 (48.0) |
| `untyped-scalar` | 8.5 | 62,600,714 (313.0) | 52,800,581 (264.0) | 9,600,852 (48.0) |
| `scalar` | 8.4 | 76,000,724 (380.0) | 52,600,553 (263.0) | 9,600,811 (48.0) |
| `scalar` | 8.5 | 75,000,714 (375.0) | 52,600,553 (263.0) | 9,600,811 (48.0) |
| `union` | 8.4 | 76,000,724 (380.0) | 54,400,553 (272.0) | 10,800,811 (54.0) |
| `union` | 8.5 | 75,000,714 (375.0) | 54,400,553 (272.0) | 10,800,811 (54.0) |
| `nullable` | 8.4 | 76,000,724 (380.0) | 54,400,586 (272.0) | 10,800,846 (54.0) |
| `nullable` | 8.5 | 75,000,714 (375.0) | 54,400,581 (272.0) | 10,800,841 (54.0) |
| `untyped-object` | 8.4 | 102,600,903 (513.0) | 90,600,765 (453.0) | 25,201,072 (126.0) |
| `untyped-object` | 8.5 | 102,600,893 (513.0) | 90,600,760 (453.0) | 25,201,067 (126.0) |
| `class` | 8.4 | 150,200,903 (751.0) | 125,200,732 (626.0) | 71,601,037 (358.0) |
| `class` | 8.5 | 149,800,893 (749.0) | 125,800,732 (629.0) | 71,001,037 (355.0) |
| `prop-untyped` | 8.4 | 26,801,103 (134.0) | 22,800,981 (114.0) | 4,401,237 (22.0) |
| `prop-untyped` | 8.5 | 26,801,110 (134.0) | 22,800,973 (114.0) | 4,401,229 (22.0) |
| `prop-typed` | 8.4 | 36,801,123 (184.0) | 32,800,950 (164.0) | 22,401,205 (112.0) |
| `prop-typed` | 8.5 | 36,801,110 (184.0) | 32,800,947 (164.0) | 22,001,202 (110.0) |

Instruction ratio, variant / reference (above 1: the variant costs more).

| Variant / reference | PHP | plain | opcache | jit |
| --- | --- | ---: | ---: | ---: |
| `scalar` / `untyped-scalar` | 8.4 | 1.214 | 0.996 | 1.000 |
| `scalar` / `untyped-scalar` | 8.5 | 1.198 | 0.996 | 1.000 |
| `union` / `untyped-scalar` | 8.4 | 1.214 | 1.030 | 1.125 |
| `union` / `untyped-scalar` | 8.5 | 1.198 | 1.030 | 1.125 |
| `nullable` / `untyped-scalar` | 8.4 | 1.214 | 1.030 | 1.125 |
| `nullable` / `untyped-scalar` | 8.5 | 1.198 | 1.030 | 1.125 |
| `class` / `untyped-object` | 8.4 | 1.464 | 1.382 | 2.841 |
| `class` / `untyped-object` | 8.5 | 1.460 | 1.389 | 2.817 |
| `prop-typed` / `prop-untyped` | 8.4 | 1.373 | 1.439 | 5.090 |
| `prop-typed` / `prop-untyped` | 8.5 | 1.373 | 1.439 | 4.999 |

Time ratio per paired round: median and 95% bootstrap interval over rounds.

| Variant / reference | PHP | opcache | jit |
| --- | --- | ---: | ---: |
| `scalar` / `untyped-scalar` | 8.4 | 1.092 [1.061, 1.122] | 1.016 [0.934, 1.045] |
| `union` / `untyped-scalar` | 8.4 | 1.133 [1.071, 1.155] | 1.008 [0.931, 1.047] |
| `nullable` / `untyped-scalar` | 8.4 | 1.151 [1.117, 1.169] | 0.989 [0.919, 1.054] |
| `class` / `untyped-object` | 8.4 | 1.233 [1.178, 1.256] | 2.480 [2.371, 2.576] |
| `prop-typed` / `prop-untyped` | 8.4 | 1.310 [1.252, 1.335] | 5.931 [5.571, 6.172] |

Timed passes per process: PHP 8.4 jit: 226 after 5 warm-up; PHP 8.4 opcache: 58 after 5 warm-up.
