# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

## [0.1.0] - 2026-12-27

### Added

- `GET /wp-json/health/v1/live`: liveness, 200 whenever PHP and WordPress respond.
- `GET /wp-json/health/v1/ready`: readiness, 200 for pass/warn and 503 (with `Retry-After`)
  for fail. Checks: database round trip, persistent object cache write/read, overdue WP-Cron
  events, free space and writability of the uploads directory, maintenance mode.
- Custom checks through the `wp_health_endpoint_checks` filter (callables or `Check`
  objects); configuration through `WP_HEALTH_ENDPOINT_*` constants, the
  `wp_health_endpoint_token` option and the `wp_health_endpoint_config` filter.
- Anonymous callers only see the overall status; the shared token (`X-Health-Token` or
  `Authorization: Bearer`) or an administrator session shows every check.
- Readiness results are cached for 5 seconds by default; `?fresh=1` bypasses the cache for
  authorized callers only.
- Integration tests that dispatch real REST requests inside the official WordPress test
  suite (wordpress-develop) against MySQL, on WordPress latest and 6.3.
- `readme.txt` in the WordPress plugin directory format.
- Release workflow that runs the whole CI suite, builds the plugin zip with `git archive`
  (checking that the plugin header, `VERSION` constant and `Stable tag` agree) and publishes
  it with `SHA256SUMS`; CI installs the zip into a real site and checks the endpoints over HTTP.

[Unreleased]: https://github.com/thanhan92f1/wp-health-endpoint/compare/v0.1.0...HEAD
[0.1.0]: https://github.com/thanhan92f1/wp-health-endpoint/releases/tag/v0.1.0
