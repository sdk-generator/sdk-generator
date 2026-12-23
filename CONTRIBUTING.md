# Contributing

Work on one branch per change. Open a pull request against `main`. Keep contract interpretation in the reader, PHP declarations in the compiler and shared HTTP or DTO behavior in the libraries that own it.

A regression test should start from a minimal source contract and verify what a consumer sees. For naming changes, compare a regeneration before and after removing or reordering an unrelated operation. For transport changes, assert the request bytes or decoded result.

```sh
composer validate --strict --no-check-lock
composer install --no-interaction --prefer-dist
bash ci/run-tests.sh
bash ci/analyse-generated.sh
composer audit --no-interaction
```

See [test coverage](tests/README.md) for static analysis and isolated installs. CI checks PHP 8.4, 8.5, 8.6 and minimum dependencies. Include usage examples and update the change log. Change `VERSION` only for an approved [release](RELEASING.md).
