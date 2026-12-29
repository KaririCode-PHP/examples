PHP 8.4: instructions of one steady pass, and e = log2(I(2n) / I(n)) at each doubling.

| Series | n | plain | opcache | jit |
| --- | ---: | ---: | ---: | ---: |
| size-disabled | 256 | 1,149,616 | 1,149,950 | 1,150,096 |
| size-disabled | 512 | 2,309,775 | 2,309,449 | 2,309,602 |
| size-disabled | 1,024 | 4,641,317 | 4,641,012 | 4,641,123 |
| size-disabled | 2,048 | 9,460,250 | 9,459,935 | 9,460,077 |
| size-disabled | 4,096 | 19,143,758 | 19,143,432 | 19,143,585 |
| size-disabled | e 256→512 | 1.01 | 1.01 | 1.01 |
| size-disabled | e 512→1,024 | 1.01 | 1.01 | 1.01 |
| size-disabled | e 1,024→2,048 | 1.03 | 1.03 | 1.03 |
| size-disabled | e 2,048→4,096 | 1.02 | 1.02 | 1.02 |
| history-full | 256 | 97,453 | 97,086 | 97,229 |
| history-full | 512 | 107,272 | 106,948 | 107,091 |
| history-full | 1,024 | 126,646 | 126,621 | 126,764 |
| history-full | 2,048 | 165,593 | 165,275 | 165,426 |
| history-full | 4,096 | 243,793 | 243,096 | 243,239 |
| history-full | e 256→512 | 0.14 | 0.14 | 0.14 |
| history-full | e 512→1,024 | 0.24 | 0.24 | 0.24 |
| history-full | e 1,024→2,048 | 0.39 | 0.38 | 0.38 |
| history-full | e 2,048→4,096 | 0.56 | 0.56 | 0.56 |
| history-bounded | 256 | 88,816 | 88,521 | 88,664 |
| history-bounded | 512 | 88,800 | 88,505 | 88,648 |
| history-bounded | 1,024 | 88,825 | 88,530 | 88,673 |
| history-bounded | 2,048 | 88,825 | 88,530 | 88,694 |
| history-bounded | 4,096 | 88,809 | 88,514 | 88,657 |
| history-bounded | e 256→512 | -0.00 | -0.00 | -0.00 |
| history-bounded | e 512→1,024 | 0.00 | 0.00 | 0.00 |
| history-bounded | e 1,024→2,048 | 0.00 | 0.00 | 0.00 |
| history-bounded | e 2,048→4,096 | -0.00 | -0.00 | -0.00 |
| history-disabled | 256 | 86,904 | 86,622 | 86,754 |
| history-disabled | 512 | 86,888 | 86,606 | 86,738 |
| history-disabled | 1,024 | 86,913 | 86,631 | 86,763 |
| history-disabled | 2,048 | 86,913 | 86,631 | 86,763 |
| history-disabled | 4,096 | 86,897 | 86,615 | 86,747 |
| history-disabled | e 256→512 | -0.00 | -0.00 | -0.00 |
| history-disabled | e 512→1,024 | 0.00 | 0.00 | 0.00 |
| history-disabled | e 1,024→2,048 | 0.00 | 0.00 | 0.00 |
| history-disabled | e 2,048→4,096 | -0.00 | -0.00 | -0.00 |

