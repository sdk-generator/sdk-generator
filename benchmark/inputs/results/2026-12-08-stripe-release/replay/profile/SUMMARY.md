## plain

| Median (µs) | A | B | C |
| --- | ---: | ---: | ---: |
| Instrumented first call | 3337.5 | 3360.8 | 3370.3 |
| All autoload | 3001.6 | 3014.4 | 3037.2 |
| Outside autoload | 338.4 | 345.4 | 334.8 |
| operation metadata (inclusive) | 117.4 | 118.8 | 116.2 |
| operation metadata (excluding autoload) | 9.3 | 9.3 | 6.8 |
| input (inclusive) | 76.3 | 89.4 | 90.0 |
| input (excluding autoload) | 2.8 | 4.0 | 3.0 |
| request preparation (inclusive) | 460.0 | 471.5 | 471.2 |
| request preparation (excluding autoload) | 68.4 | 69.9 | 71.4 |
| security (inclusive) | 110.7 | 111.0 | 115.2 |
| security (excluding autoload) | 4.6 | 4.7 | 4.8 |
| request URL (inclusive) | 1.6 | 2.9 | 1.9 |
| request URL (excluding autoload) | 1.6 | 2.9 | 1.9 |
| PSR-7 and transport (inclusive) | 1476.9 | 1462.6 | 1466.3 |
| PSR-7 and transport (excluding autoload) | 178.7 | 179.3 | 174.2 |
| response classification (inclusive) | 36.2 | 35.7 | 34.7 |
| response classification (excluding autoload) | 13.1 | 12.8 | 11.6 |
| response decoding and hydration (inclusive) | 1024.3 | 1032.8 | 1029.7 |
| response decoding and hydration (excluding autoload) | 44.3 | 47.0 | 44.9 |

## file-cache

| Median (µs) | A | B | C |
| --- | ---: | ---: | ---: |
| Instrumented first call | 1224.4 | 1249.2 | 1248.2 |
| All autoload | 905.9 | 923.8 | 919.5 |
| Outside autoload | 317.7 | 325.1 | 326.0 |
| operation metadata (inclusive) | 46.0 | 46.4 | 43.7 |
| operation metadata (excluding autoload) | 9.9 | 10.1 | 8.3 |
| input (inclusive) | 28.5 | 31.0 | 30.1 |
| input (excluding autoload) | 2.8 | 2.9 | 2.7 |
| request preparation (inclusive) | 169.9 | 173.1 | 172.0 |
| request preparation (excluding autoload) | 59.1 | 62.4 | 62.1 |
| security (inclusive) | 35.6 | 36.5 | 37.5 |
| security (excluding autoload) | 4.0 | 5.1 | 5.1 |
| request URL (inclusive) | 1.7 | 1.9 | 1.9 |
| request URL (excluding autoload) | 1.7 | 1.9 | 1.9 |
| PSR-7 and transport (inclusive) | 573.6 | 578.2 | 571.7 |
| PSR-7 and transport (excluding autoload) | 172.7 | 173.3 | 172.9 |
| response classification (inclusive) | 24.9 | 24.3 | 26.3 |
| response classification (excluding autoload) | 13.8 | 13.5 | 13.9 |
| response decoding and hydration (inclusive) | 315.3 | 328.3 | 326.1 |
| response decoding and hydration (excluding autoload) | 39.1 | 39.9 | 40.7 |
