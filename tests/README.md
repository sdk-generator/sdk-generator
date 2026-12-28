# Tests

Run from the root with Composer dependencies installed and PHP 8.4+ with intl, cURL and tokenizer.

```sh
bash ci/run-tests.sh
php vendor/bin/phpstan analyse --level=max --no-progress --memory-limit=1G src/Compiler.php src/Compiler
php vendor/bin/phpstan analyse --level=4 --no-progress --memory-limit=1G src bin
bash ci/analyse-generated.sh
```

The first command lints PHP, checks autoloading and runs PHPUnit. The last generates the fixture packages, runs PHPStan on their source and installs selected packages in independent Composer projects. Use a fresh output directory with `bash ci/analyse-generated.sh /tmp/check --analyse-only` to skip dependency installation.

- [Compiler tests](CompilerTest.php) cover isolated runs and all-or-nothing writes. [CLI tests](GeneratedPackageIntegrationTest.php) include a separate consumer process.
- [Stable name tests](StableNamesTest.php) remove endpoints and reorder schemas. They check shared DTOs, standalone declarations, collections, enum names and the imports that use them. [Model tests](GeneratedModelsTest.php) exercise unions, aliases, recursion and collections.
- [Operations](CompiledOperationsTest.php), [parameters](ParameterEncodingTest.php), [scope binding](OAuthSecurityTest.php) and [representations](RepresentationAlternativesGenerationTest.php) inspect actual requests and responses with a local transport.
- [Accounts](../ci/accounts.php) uses only dependencies installed in the generated SDK. [Package checks](preview-smoke.php) exercise the installable examples.

Keep fixtures small and synthetic. Never include a real token, account, signed URL or unsanitized capture. Store performance harnesses and samples in [SDK Benchmark](https://github.com/sdk-generator/sdk-benchmark).
