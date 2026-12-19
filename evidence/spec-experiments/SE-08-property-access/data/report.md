Instructions of one steady pass (500,000 reads per pass); per read in brackets.

| Lane | PHP | plain | opcache | jit |
| --- | --- | ---: | ---: | ---: |
| `readonly-property` | 8.4 | 55,000,789 (110.0) | 49,500,651 (99.0) | 8,500,928 (17.0) |
| `readonly-property` | 8.5 | 55,000,779 (110.0) | 49,500,646 (99.0) | 8,500,923 (17.0) |
| `private-set` | 8.4 | 55,000,789 (110.0) | 49,500,651 (99.0) | 8,500,928 (17.0) |
| `private-set` | 8.5 | 55,000,779 (110.0) | 49,500,646 (99.0) | 8,500,923 (17.0) |
| `plain-property` | 8.4 | 55,000,789 (110.0) | 49,500,651 (99.0) | 8,500,928 (17.0) |
| `plain-property` | 8.5 | 55,000,779 (110.0) | 49,500,646 (99.0) | 8,500,923 (17.0) |
| `getter-method` | 8.4 | 139,000,789 (278.0) | 119,500,651 (239.0) | 33,500,915 (67.0) |
| `getter-method` | 8.5 | 136,500,779 (273.0) | 119,500,646 (239.0) | 33,500,910 (67.0) |
| `virtual-hook` | 8.4 | 139,500,789 (279.0) | 130,500,651 (261.0) | 273,000,928 (546.0) |
| `virtual-hook` | 8.5 | 137,000,779 (274.0) | 128,000,646 (256.0) | 273,000,923 (546.0) |
| `query-method` | 8.4 | 151,500,769 (303.0) | 142,500,651 (285.0) | 36,000,915 (72.0) |
| `query-method` | 8.5 | 149,000,779 (298.0) | 140,000,646 (280.0) | 36,000,910 (72.0) |

Instruction ratio, variant / reference (above 1: the variant costs more).

| Variant / reference | PHP | plain | opcache | jit |
| --- | --- | ---: | ---: | ---: |
| `private-set` / `readonly-property` | 8.4 | 1.000 | 1.000 | 1.000 |
| `private-set` / `readonly-property` | 8.5 | 1.000 | 1.000 | 1.000 |
| `plain-property` / `readonly-property` | 8.4 | 1.000 | 1.000 | 1.000 |
| `plain-property` / `readonly-property` | 8.5 | 1.000 | 1.000 | 1.000 |
| `getter-method` / `readonly-property` | 8.4 | 2.527 | 2.414 | 3.941 |
| `getter-method` / `readonly-property` | 8.5 | 2.482 | 2.414 | 3.941 |
| `virtual-hook` / `query-method` | 8.4 | 0.921 | 0.916 | 7.583 |
| `virtual-hook` / `query-method` | 8.5 | 0.919 | 0.914 | 7.583 |
| `virtual-hook` / `readonly-property` | 8.4 | 2.536 | 2.636 | 32.114 |
| `virtual-hook` / `readonly-property` | 8.5 | 2.491 | 2.586 | 32.114 |

Time ratio per paired round: median and 95% bootstrap interval over rounds.

| Variant / reference | PHP | opcache | jit |
| --- | --- | ---: | ---: |
| `private-set` / `readonly-property` | 8.4 | 0.989 [0.970, 0.999] | 1.027 [0.982, 1.063] |
| `plain-property` / `readonly-property` | 8.4 | 1.025 [0.975, 1.055] | 1.039 [0.938, 1.084] |
| `getter-method` / `readonly-property` | 8.4 | 2.356 [2.299, 2.421] | 4.803 [4.547, 5.129] |
| `virtual-hook` / `query-method` | 8.4 | 1.029 [0.952, 1.056] | 6.507 [6.234, 7.169] |
| `virtual-hook` / `readonly-property` | 8.4 | 2.844 [2.744, 2.919] | 32.557 [31.326, 34.744] |

Timed passes per process: PHP 8.4 jit: 237 after 5 warm-up; PHP 8.4 opcache: 66 after 5 warm-up.
