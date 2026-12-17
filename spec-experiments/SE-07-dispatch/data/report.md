Instructions of one steady pass (4,096 shapes per pass); per shape in brackets.

| Lane | PHP | plain | opcache | jit |
| --- | --- | ---: | ---: | ---: |
| `polymorphic` | 8.4 | 1,989,989 (485.8) | 1,799,358 (439.3) | 1,142,230 (278.9) |
| `polymorphic` | 8.5 | 1,969,494 (480.8) | 1,799,353 (439.3) | 1,142,225 (278.9) |
| `match-enum` | 8.4 | 2,178,405 (531.8) | 2,108,606 (514.8) | 1,051,071 (256.6) |
| `match-enum` | 8.5 | 2,178,390 (531.8) | 2,108,601 (514.8) | 1,049,038 (256.1) |
| `switch` | 8.4 | 1,558,885 (380.6) | 1,542,334 (376.5) | 422,355 (103.1) |
| `switch` | 8.5 | 1,558,870 (380.6) | 1,542,329 (376.5) | 420,302 (102.6) |
| `table` | 8.4 | 1,643,877 (401.3) | 1,615,038 (394.3) | 468,435 (114.4) |
| `table` | 8.5 | 1,643,862 (401.3) | 1,615,054 (394.3) | 468,430 (114.4) |

Instruction ratio, variant / reference (above 1: the variant costs more).

| Variant / reference | PHP | plain | opcache | jit |
| --- | --- | ---: | ---: | ---: |
| `match-enum` / `polymorphic` | 8.4 | 1.095 | 1.172 | 0.920 |
| `match-enum` / `polymorphic` | 8.5 | 1.106 | 1.172 | 0.918 |
| `switch` / `polymorphic` | 8.4 | 0.783 | 0.857 | 0.370 |
| `switch` / `polymorphic` | 8.5 | 0.792 | 0.857 | 0.368 |
| `table` / `polymorphic` | 8.4 | 0.826 | 0.898 | 0.410 |
| `table` / `polymorphic` | 8.5 | 0.835 | 0.898 | 0.410 |

Time ratio per paired round: median and 95% bootstrap interval over rounds.

| Variant / reference | PHP | opcache | jit |
| --- | --- | ---: | ---: |
| `match-enum` / `polymorphic` | 8.4 | 1.083 [0.985, 1.106] | 0.924 [0.890, 0.965] |
| `switch` / `polymorphic` | 8.4 | 0.830 [0.774, 0.860] | 0.408 [0.398, 0.431] |
| `table` / `polymorphic` | 8.4 | 0.745 [0.719, 0.821] | 0.408 [0.394, 0.414] |

Timed passes per process: PHP 8.4 jit: 2400 after 5 warm-up; PHP 8.4 opcache: 1624 after 5 warm-up.
