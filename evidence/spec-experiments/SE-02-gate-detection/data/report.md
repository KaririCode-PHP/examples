Calibration and instruction gate (one steady pass per lane; flagged above 1%).

| Mode | Condition | Extra iterations | Instructions | Ratio to base | Gate flags |
| --- | --- | ---: | ---: | ---: | --- |
| jit | identical | 0 | 60,276,781 | 1.0000 | no |
| jit | plus05 | 25,112 | 60,578,477 | 1.0050 | no |
| jit | plus2 | 100,447 | 61,482,497 | 1.0200 | yes |
| jit | plus5 | 251,118 | 63,290,549 | 1.0500 | yes |
| opcache | identical | 0 | 64,452,911 | 1.0000 | no |
| opcache | plus05 | 3,883 | 64,775,216 | 1.0050 | no |
| opcache | plus2 | 15,531 | 65,742,000 | 1.0200 | yes |
| opcache | plus5 | 38,827 | 67,675,568 | 1.0500 | yes |

Time check: 40 decisions per condition, each the median of 5 fresh runs per side, flagged above 1%.

| Mode | Condition | Flagged | Rate | Wilson 95% |
| --- | --- | ---: | ---: | --- |
| jit | identical | 11/40 | 28% | [16%, 43%] |
| jit | plus05 | 17/40 | 42% | [29%, 58%] |
| jit | plus2 | 28/40 | 70% | [55%, 82%] |
| jit | plus5 | 32/40 | 80% | [65%, 90%] |
| opcache | identical | 12/40 | 30% | [18%, 45%] |
| opcache | plus05 | 13/40 | 32% | [20%, 48%] |
| opcache | plus2 | 20/40 | 50% | [35%, 65%] |
| opcache | plus5 | 32/40 | 80% | [65%, 90%] |

Run-to-run spread of the base lane (coefficient of variation of single runs): jit 11.21%; opcache 16.16%.
Timed passes per process: jit 10 after 3 warm-up; opcache 17 after 3 warm-up.
