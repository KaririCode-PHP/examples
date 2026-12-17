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
