Instructions of one steady pass (20,000 elements per pass); per element in brackets.

| Lane | PHP | plain | opcache | jit |
| --- | --- | ---: | ---: | ---: |
| `foreach-any` | 8.4 | 2,221,382 (111.1) | 1,701,181 (85.1) | 561,523 (28.1) |
| `foreach-any` | 8.5 | 2,221,367 (111.1) | 1,701,176 (85.1) | 561,518 (28.1) |
| `array-any` | 8.4 | 11,562,531 (578.1) | 10,542,313 (527.1) | 9,702,545 (485.1) |
| `array-any` | 8.5 | 10,902,487 (545.1) | 9,982,282 (499.1) | 9,102,516 (455.1) |
| `array-any-arrow` | 8.4 | 11,562,545 (578.1) | 10,942,313 (547.1) | 9,702,545 (485.1) |
| `array-any-arrow` | 8.5 | 10,902,501 (545.1) | 10,382,282 (519.1) | 9,102,516 (455.1) |
| `foreach-find` | 8.4 | 2,221,403 (111.1) | 1,701,216 (85.1) | 561,578 (28.1) |
| `foreach-find` | 8.5 | 2,221,388 (111.1) | 1,701,226 (85.1) | 561,568 (28.1) |
| `array-find` | 8.4 | 11,562,558 (578.1) | 10,942,363 (547.1) | 9,702,595 (485.1) |
| `array-find` | 8.5 | 10,902,522 (545.1) | 10,382,335 (519.1) | 9,102,569 (455.1) |
| `foreach-count` | 8.4 | 2,671,271 (133.6) | 2,591,152 (129.6) | 811,429 (40.6) |
| `foreach-count` | 8.5 | 2,671,256 (133.6) | 2,591,142 (129.6) | 821,453 (41.1) |
| `array-filter-count` | 8.4 | 11,080,907 (554.0) | 9,640,677 (482.0) | 9,040,775 (452.0) |
| `array-filter-count` | 8.5 | 10,440,863 (522.0) | 9,100,725 (455.0) | 8,460,823 (423.0) |
| `foreach-map` | 8.4 | 4,161,025 (208.1) | 4,177,235 (208.9) | 2,517,504 (125.9) |
| `foreach-map` | 8.5 | 4,161,004 (208.1) | 4,177,213 (208.9) | 2,517,508 (125.9) |
| `array-map-arrow` | 8.4 | 9,882,654 (494.1) | 9,702,492 (485.1) | 8,442,555 (422.1) |
| `array-map-arrow` | 8.5 | 8,542,638 (427.1) | 8,362,486 (418.1) | 7,162,549 (358.1) |
| `array-map-fcc` | 8.4 | 9,882,750 (494.1) | 9,702,588 (485.1) | 8,442,651 (422.1) |
| `array-map-fcc` | 8.5 | 8,422,735 (421.1) | 8,242,583 (412.1) | 7,042,646 (352.1) |

Instruction ratio, variant / reference (above 1: the variant costs more).

| Variant / reference | PHP | plain | opcache | jit |
| --- | --- | ---: | ---: | ---: |
| `array-any` / `foreach-any` | 8.4 | 5.205 | 6.197 | 17.279 |
| `array-any` / `foreach-any` | 8.5 | 4.908 | 5.868 | 16.211 |
| `array-any-arrow` / `foreach-any` | 8.4 | 5.205 | 6.432 | 17.279 |
| `array-any-arrow` / `foreach-any` | 8.5 | 4.908 | 6.103 | 16.211 |
| `array-find` / `foreach-find` | 8.4 | 5.205 | 6.432 | 17.277 |
| `array-find` / `foreach-find` | 8.5 | 4.908 | 6.103 | 16.209 |
| `array-filter-count` / `foreach-count` | 8.4 | 4.148 | 3.721 | 11.142 |
| `array-filter-count` / `foreach-count` | 8.5 | 3.909 | 3.512 | 10.300 |
| `array-map-arrow` / `foreach-map` | 8.4 | 2.375 | 2.323 | 3.354 |
| `array-map-arrow` / `foreach-map` | 8.5 | 2.053 | 2.002 | 2.845 |
| `array-map-fcc` / `foreach-map` | 8.4 | 2.375 | 2.323 | 3.354 |
| `array-map-fcc` / `foreach-map` | 8.5 | 2.024 | 1.973 | 2.797 |

Time ratio per paired round: median and 95% bootstrap interval over rounds.

| Variant / reference | PHP | opcache | jit |
| --- | --- | ---: | ---: |
| `array-any` / `foreach-any` | 8.4 | 8.144 [7.875, 8.572] | 20.761 [19.684, 22.714] |
| `array-any-arrow` / `foreach-any` | 8.4 | 8.615 [8.134, 8.947] | 20.662 [19.947, 23.109] |
| `array-find` / `foreach-find` | 8.4 | 8.702 [8.230, 8.892] | 20.633 [18.633, 22.083] |
| `array-filter-count` / `foreach-count` | 8.4 | 3.715 [3.596, 4.087] | 10.720 [10.374, 11.332] |
| `array-map-arrow` / `foreach-map` | 8.4 | 2.327 [2.155, 2.398] | 4.086 [3.933, 4.215] |
| `array-map-fcc` / `foreach-map` | 8.4 | 2.330 [2.079, 2.546] | 4.182 [3.904, 4.443] |

Timed passes per process: PHP 8.4 jit: 3851 after 5 warm-up; PHP 8.4 opcache: 1884 after 5 warm-up.
