# Contributing to Cicada

Use a Git checkout and PHP 8.4 or 8.5. Run the tests from the repository root.
Stop any local server that uses port 8080 first.

```sh
sh native/tests/run.sh
php -n native/tests/endurance.php
composer validate --strict
sh tools/test-package.sh
```

The package test also requires Composer 2, Python 3, unzip and sha256sum on Linux.
On macOS it uses shasum. It installs the checkout in a temporary project and checks the ZIP.

Keep the core usable with only PHP. Add a regression test for a bug and an example for a public API change.
For performance changes include the PHP version, hardware, relevant workload and before and after results.
Use the [HTTP harness](benchmarks/http/) to compare frameworks.

Open a pull request against main. Describe what changed and which tests you ran.
Use the [security policy](SECURITY.md) for private reports.
