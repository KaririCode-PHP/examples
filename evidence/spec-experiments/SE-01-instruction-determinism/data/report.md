H1a. Steady-pass instructions over ten repeats.

| PHP | Mode | Minimum | Maximum | Relative range |
| --- | --- | ---: | ---: | ---: |
| 8.4 | jit | 275,061,155 | 275,061,155 | 0.00e+00 |
| 8.4 | opcache | 292,994,654 | 292,994,674 | 6.83e-08 |
| 8.4 | plain | 304,655,233 | 304,655,233 | 0.00e+00 |
| 8.5 | jit | 254,490,316 | 254,490,337 | 8.25e-08 |
| 8.5 | opcache | 274,348,573 | 274,348,573 | 0.00e+00 |
| 8.5 | plain | 284,338,549 | 284,338,549 | 0.00e+00 |

H1b. Steady-pass instructions by environment padding.

| PHP | Mode | 0 B | 512 B | 4096 B | 32768 B | Relative range |
| --- | --- | ---: | ---: | ---: | ---: | ---: |
| 8.4 | jit | 275,061,155 | 275,061,155 | 275,061,155 | 275,061,149 | 2.18e-08 |
| 8.4 | opcache | 292,994,654 | 292,994,654 | 292,994,654 | 292,994,654 | 0.00e+00 |
| 8.4 | plain | 304,655,233 | 304,655,233 | 304,655,233 | 304,655,233 | 0.00e+00 |
| 8.5 | jit | 254,490,337 | 254,490,337 | 254,490,332 | 254,359,321 | 5.15e-04 |
| 8.5 | opcache | 274,348,573 | 274,348,565 | 274,348,565 | 274,348,565 | 2.92e-08 |
| 8.5 | plain | 284,338,549 | 284,338,549 | 284,338,532 | 284,207,496 | 4.61e-04 |

H1c. JIT lanes with and without `--smc-check=all-non-file`.

| PHP | Default | all-non-file | Relative difference |
| --- | ---: | ---: | ---: |
| 8.4 | 275,061,155 | 275,061,155 | 0.00e+00 |
| 8.5 | 254,490,337 | 254,490,337 | 0.00e+00 |

H1d. Time per pass, PHP 8.4 opcache, 15 interleaved runs per padding (9 timed passes each).

| Padding | Median ns per pass | Coefficient of variation | Median / median at 0 B |
| --- | ---: | ---: | ---: |
| 0 B | 27,580,445 | 4.54% | 1.0000 |
| 512 B | 27,663,500 | 7.22% | 1.0030 |
| 4096 B | 27,768,644 | 6.11% | 1.0068 |
| 32768 B | 27,889,362 | 7.26% | 1.0112 |
