Instructions of one steady pass (100,000 calls per pass); per call in brackets.

| Lane | PHP | plain | opcache | jit |
| --- | --- | ---: | ---: | ---: |
| `positional3` | 8.4 | 39,201,013 (392.0) | 28,800,842 (288.0) | 5,101,110 (51.0) |
| `positional3` | 8.5 | 38,700,998 (387.0) | 28,000,837 (280.0) | 4,901,105 (49.0) |
| `named3` | 8.4 | 65,201,013 (652.0) | 61,500,863 (615.0) | 40,501,134 (405.0) |
| `named3` | 8.5 | 64,700,998 (647.0) | 60,700,873 (607.0) | 40,301,124 (403.0) |
| `named3-reordered` | 8.4 | 69,701,013 (697.0) | 66,000,883 (660.0) | 45,101,154 (451.0) |
| `named3-reordered` | 8.5 | 69,200,998 (692.0) | 65,200,873 (652.0) | 44,901,124 (449.0) |
| `positional5` | 8.4 | 51,101,013 (511.0) | 38,600,842 (386.0) | 6,201,110 (62.0) |
| `positional5` | 8.5 | 50,600,998 (506.0) | 37,800,837 (378.0) | 6,001,105 (60.0) |
| `named5` | 8.4 | 93,501,013 (935.0) | 89,300,883 (893.0) | 62,401,134 (624.0) |
| `named5` | 8.5 | 93,000,998 (930.0) | 88,500,873 (885.0) | 62,201,124 (622.0) |
| `fn-positional3` | 8.4 | 38,000,724 (380.0) | 26,300,553 (263.0) | 4,800,811 (48.0) |
| `fn-positional3` | 8.5 | 37,500,714 (375.0) | 26,300,553 (263.0) | 4,800,811 (48.0) |
| `fn-named3` | 8.4 | 64,000,724 (640.0) | 59,000,594 (590.0) | 40,200,835 (402.0) |
| `fn-named3` | 8.5 | 63,500,714 (635.0) | 59,000,589 (590.0) | 40,200,830 (402.0) |
| `internal-positional` | 8.4 | 116,349,788 (1,163.5) | 108,949,617 (1,089.5) | 72,049,893 (720.5) |
| `internal-positional` | 8.5 | 117,149,778 (1,171.5) | 109,749,617 (1,097.5) | 72,849,893 (728.5) |
| `internal-named` | 8.4 | 116,349,788 (1,163.5) | 108,949,617 (1,089.5) | 72,049,893 (720.5) |
| `internal-named` | 8.5 | 117,149,778 (1,171.5) | 109,749,617 (1,097.5) | 72,849,893 (728.5) |

Instruction ratio, variant / reference (above 1: the variant costs more).

| Variant / reference | PHP | plain | opcache | jit |
| --- | --- | ---: | ---: | ---: |
| `named3` / `positional3` | 8.4 | 1.663 | 2.135 | 7.940 |
| `named3` / `positional3` | 8.5 | 1.672 | 2.168 | 8.223 |
| `named3-reordered` / `positional3` | 8.4 | 1.778 | 2.292 | 8.841 |
| `named3-reordered` / `positional3` | 8.5 | 1.788 | 2.329 | 9.161 |
| `named5` / `positional5` | 8.4 | 1.830 | 2.313 | 10.063 |
| `named5` / `positional5` | 8.5 | 1.838 | 2.341 | 10.365 |
| `fn-named3` / `fn-positional3` | 8.4 | 1.684 | 2.243 | 8.374 |
| `fn-named3` / `fn-positional3` | 8.5 | 1.693 | 2.243 | 8.374 |
| `fn-positional3` / `positional3` | 8.4 | 0.969 | 0.913 | 0.941 |
| `fn-positional3` / `positional3` | 8.5 | 0.969 | 0.939 | 0.980 |
| `internal-named` / `internal-positional` | 8.4 | 1.000 | 1.000 | 1.000 |
| `internal-named` / `internal-positional` | 8.5 | 1.000 | 1.000 | 1.000 |

Time ratio per paired round: median and 95% bootstrap interval over rounds.

| Variant / reference | PHP | opcache | jit |
| --- | --- | ---: | ---: |
| `named3` / `positional3` | 8.4 | 1.663 [1.629, 1.715] | 4.491 [4.431, 4.615] |
| `named3-reordered` / `positional3` | 8.4 | 1.918 [1.870, 2.032] | 5.050 [4.878, 5.169] |
| `named5` / `positional5` | 8.4 | 1.843 [1.770, 1.906] | 6.129 [6.025, 6.485] |
| `fn-named3` / `fn-positional3` | 8.4 | 1.673 [1.634, 1.706] | 4.419 [4.381, 4.496] |
| `fn-positional3` / `positional3` | 8.4 | 0.993 [0.983, 1.017] | 0.997 [0.980, 1.041] |
| `internal-named` / `internal-positional` | 8.4 | 1.006 [0.994, 1.042] | 0.983 [0.960, 1.003] |

Timed passes per process: PHP 8.4 jit: 432 after 5 warm-up; PHP 8.4 opcache: 109 after 5 warm-up.
