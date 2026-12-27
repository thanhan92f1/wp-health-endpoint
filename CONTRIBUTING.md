# Contributing

Thanks for taking the time to contribute!

## Development setup

```sh
git clone https://github.com/thanhan92f1/wp-health-endpoint.git
cd wp-health-endpoint
composer install
```

## Checks

These run in CI on PHP 8.2, 8.3 and 8.4 and must pass before a pull request is merged:

```sh
composer lint      # PHP_CodeSniffer with the WordPress Coding Standards
composer analyse   # PHPStan with szepeviktor/phpstan-wordpress
composer test      # PHPUnit unit tests (Brain Monkey, no WordPress needed)
```

Integration tests run the REST routes inside the official WordPress test suite
against MySQL. See `bin/run-integration-tests.sh` for how CI sets them up; you
can run the same script locally if you have a disposable MySQL database.

## Pull requests

1. Keep changes focused; one topic per pull request.
2. Add or update tests for behaviour changes.
3. Add a line to the `Unreleased` section of `CHANGELOG.md`.
4. Anonymous responses must never reveal more than the overall status.

## Building the zip

```sh
bin/build-zip.sh              # dist/wp-health-endpoint-<version>.zip + SHA256SUMS
```

The version in the plugin header, the `VERSION` constant and `Stable tag` in
`readme.txt` must match; the script refuses to build otherwise. Releases are
built by the `Release` workflow when a `v*` tag is pushed.
