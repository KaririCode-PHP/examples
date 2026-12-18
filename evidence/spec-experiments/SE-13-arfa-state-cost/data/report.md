PHP 8.4: instructions of one steady pass, and e = log2(I(2n) / I(n)) at each doubling.

| Series | n | plain | opcache | jit |
| --- | ---: | ---: | ---: | ---: |
| size-disabled | 256 | 1,125,270 | 1,125,390 | 1,125,543 |
| size-disabled | 512 | 2,259,733 | 2,259,429 | 2,259,561 |
| size-disabled | 1,024 | 4,541,210 | 4,540,906 | 4,541,038 |
| size-disabled | 2,048 | 9,260,007 | 9,259,693 | 9,259,843 |
| size-disabled | 4,096 | 18,743,252 | 18,742,948 | 18,743,080 |
| size-disabled | e 256→512 | 1.01 | 1.01 | 1.01 |
| size-disabled | e 512→1,024 | 1.01 | 1.01 | 1.01 |
| size-disabled | e 1,024→2,048 | 1.03 | 1.03 | 1.03 |
| size-disabled | e 2,048→4,096 | 1.02 | 1.02 | 1.02 |
| history-full | 256 | 95,932 | 95,637 | 95,780 |
| history-full | 512 | 105,695 | 105,309 | 105,472 |
| history-full | 1,024 | 125,110 | 124,903 | 125,080 |
| history-full | 2,048 | 164,105 | 163,774 | 163,926 |
| history-full | 4,096 | 241,942 | 242,011 | 242,148 |
| history-full | e 256→512 | 0.14 | 0.14 | 0.14 |
| history-full | e 512→1,024 | 0.24 | 0.25 | 0.25 |
| history-full | e 1,024→2,048 | 0.39 | 0.39 | 0.39 |
| history-full | e 2,048→4,096 | 0.56 | 0.56 | 0.56 |
| history-bounded | 256 | 87,306 | 86,997 | 87,147 |
| history-bounded | 512 | 87,270 | 86,981 | 87,131 |
| history-bounded | 1,024 | 87,320 | 87,011 | 87,161 |
| history-bounded | 2,048 | 87,320 | 87,031 | 87,161 |
| history-bounded | 4,096 | 87,304 | 86,995 | 87,165 |
| history-bounded | e 256→512 | -0.00 | -0.00 | -0.00 |
| history-bounded | e 512→1,024 | 0.00 | 0.00 | 0.00 |
| history-bounded | e 1,024→2,048 | 0.00 | 0.00 | 0.00 |
| history-bounded | e 2,048→4,096 | -0.00 | -0.00 | 0.00 |
| history-disabled | 256 | 85,346 | 85,079 | 85,218 |
| history-disabled | 512 | 85,330 | 85,063 | 85,202 |
| history-disabled | 1,024 | 85,360 | 85,113 | 85,232 |
| history-disabled | 2,048 | 85,360 | 85,093 | 85,232 |
| history-disabled | 4,096 | 85,364 | 85,077 | 85,216 |
| history-disabled | e 256→512 | -0.00 | -0.00 | -0.00 |
| history-disabled | e 512→1,024 | 0.00 | 0.00 | 0.00 |
| history-disabled | e 1,024→2,048 | 0.00 | -0.00 | 0.00 |
| history-disabled | e 2,048→4,096 | 0.00 | -0.00 | -0.00 |

