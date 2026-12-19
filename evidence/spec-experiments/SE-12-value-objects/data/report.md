Instructions of one steady pass (10,000 addresss per pass); per address in brackets.

| Lane | PHP | plain | opcache | jit |
| --- | --- | ---: | ---: | ---: |
| `primitive` | 8.4 | 129,348,331 (12,934.8) | 126,608,154 (12,660.8) | 117,658,666 (11,765.9) |
| `primitive` | 8.5 | 129,308,314 (12,930.8) | 126,468,153 (12,646.8) | 117,778,683 (11,777.9) |
| `value-object` | 8.4 | 141,408,331 (14,140.8) | 139,228,154 (13,922.8) | 129,958,666 (12,995.9) |
| `value-object` | 8.5 | 141,438,314 (14,143.8) | 139,108,153 (13,910.8) | 130,008,683 (13,000.9) |

Instruction ratio, variant / reference (above 1: the variant costs more).

| Variant / reference | PHP | plain | opcache | jit |
| --- | --- | ---: | ---: | ---: |
| `value-object` / `primitive` | 8.4 | 1.093 | 1.100 | 1.105 |
| `value-object` / `primitive` | 8.5 | 1.094 | 1.100 | 1.104 |

Time ratio per paired round: median and 95% bootstrap interval over rounds.

| Variant / reference | PHP | opcache | jit |
| --- | --- | ---: | ---: |
| `value-object` / `primitive` | 8.4 | 1.133 [1.091, 1.159] | 1.127 [1.050, 1.141] |

Timed passes per process: PHP 8.4 jit: 22 after 5 warm-up; PHP 8.4 opcache: 20 after 5 warm-up.
