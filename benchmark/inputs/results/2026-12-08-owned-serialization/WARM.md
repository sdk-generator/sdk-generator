# Object-owned serialization: warm request preparation

21 rotating, interleaved trials; 20,000 calls per sample; OPcache disabled.

| Scenario | Legacy before µs | Separate before µs | Owned serialization µs | Legacy current runtime µs |
| --- | ---: | ---: | ---: | ---: |
| form | 11.548 | 11.969 | 10.993 | 11.041 |
| json | 14.067 | 15.560 | 12.483 | 13.550 |
| query-header-cookie | 19.491 | 20.934 | 17.994 | 18.889 |
