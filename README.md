# wp-health-endpoint

[![CI](https://github.com/thanhan92f1/wp-health-endpoint/actions/workflows/ci.yml/badge.svg)](https://github.com/thanhan92f1/wp-health-endpoint/actions/workflows/ci.yml)
[![License: GPL v2 or later](https://img.shields.io/badge/license-GPL--2.0--or--later-blue.svg)](LICENSE)

A small WordPress plugin that gives load balancers, Kubernetes probes and
uptime monitors **real health endpoints**: they answer `200` when the site can
serve traffic and `503` when it cannot, instead of a page that happens to load.

```console
$ curl -i https://example.com/wp-json/health/v1/ready
HTTP/1.1 200 OK
Cache-Control: no-store, no-cache, must-revalidate, max-age=0
Content-Type: application/json; charset=UTF-8

{"status":"pass"}
```

## Why

People running WordPress behind load balancers or in Kubernetes keep asking
how to health-check it properly:

* Probing the home page or `wp-login.php` is slow, may be answered by a page
  cache, and says nothing about the object cache or WP-Cron.
* A static `health.php` returns `200` even when WordPress cannot work.
* Probes on WordPress pages misbehave during plugin updates and maintenance mode.

Examples of the question in the wild:

* Bitnami Helm chart: [health check fails during plugin updates](https://github.com/bitnami/charts/issues/3019)
* DigitalOcean community: [how to get health checks to work on a Kubernetes load balancer](https://www.digitalocean.com/community/questions/how-to-get-health-checks-to-work-on-kubernetes-load-balancer)
* Presslabs docs: [setting a custom WordPress readiness probe](https://www.presslabs.com/docs/dashboard/advanced-usage/set-custom-wordpress-readiness-probe/)
* Kubernetes docs: [liveness, readiness and startup probes](https://kubernetes.io/docs/concepts/workloads/pods/probes/)

## Endpoints

| Route | Answers | Use for |
| --- | --- | --- |
| `GET /wp-json/health/v1/live` | `200 {"status":"pass"}` whenever PHP and WordPress respond | liveness, "is the process alive" |
| `GET /wp-json/health/v1/ready` | `200` for `pass`/`warn`, `503` (with `Retry-After`) for `fail` | readiness, load balancer health checks, uptime monitors |

Without pretty permalinks use `/?rest_route=/health/v1/ready`. `HEAD` works too.

### Readiness checks

| Check | Fails when | Warns when |
| --- | --- | --- |
| `database` | `SELECT 1` through `$wpdb` fails | |
| `object_cache` | a value written to the persistent object cache (Redis, Memcached, ...) does not come back; skipped without an object-cache drop-in | |
| `cron` | an event is late by `WP_HEALTH_ENDPOINT_CRON_FAIL` seconds (off by default) | an event is late by 15 minutes (`WP_HEALTH_ENDPOINT_CRON_WARN`) |
| `disk` | less than 100 MiB free in the uploads directory | less than 1 GiB free, uploads directory missing or not writable, free space unknown |
| `maintenance` | WordPress is in maintenance mode | |
| your own | see [custom checks](#custom-checks) | |

The overall status is the worst one (`skip` does not count). Only `fail` turns
into `503`, so a late cron job or a filling disk shows up in your monitoring
without taking the site out of the load balancer.

### Detailed output

Anonymous callers only ever get `{"status": "..."}`. Send the shared token, or
be logged in as an administrator, to see every check:

```console
$ curl -s -H "X-Health-Token: $TOKEN" https://example.com/wp-json/health/v1/ready
{
  "status": "warn",
  "checks": {
    "database":     {"status": "pass", "message": "", "duration_ms": 0.41, "data": {"latency_ms": 0.38}},
    "object_cache": {"status": "skip", "message": "No persistent object cache is configured.", "duration_ms": 0.01},
    "cron":         {"status": "warn", "message": "2 scheduled event(s) late, the oldest by 1840 seconds.", "duration_ms": 0.05,
                     "data": {"due_events": 2, "late_events": 2, "max_lag_seconds": 1840, "wp_cron_disabled": true}},
    "disk":         {"status": "pass", "message": "", "duration_ms": 0.02, "data": {"free_bytes": 52613349376}},
    "maintenance":  {"status": "pass", "message": "", "duration_ms": 0.01}
  },
  "generated_at": "2026-01-02T03:04:05Z",
  "duration_ms": 0.6,
  "cached": false,
  "version": "0.1.0"
}
```

`Authorization: Bearer <token>` works as well. With the token, `?fresh=1`
skips the result cache.

## Installation

Download `wp-health-endpoint-<version>.zip` from the
[releases](https://github.com/thanhan92f1/wp-health-endpoint/releases), check it
against `SHA256SUMS`, then upload it under *Plugins > Add New > Upload Plugin* or:

```sh
sha256sum -c SHA256SUMS
wp plugin install wp-health-endpoint-0.1.0.zip --activate
```

To make sure nobody can deactivate it from the admin, you can also drop the
`wp-health-endpoint` folder into `wp-content/mu-plugins/` together with a
one-line loader (`<?php require __DIR__ . '/wp-health-endpoint/wp-health-endpoint.php';`).

## Configuration

There is no settings screen. Everything is optional and set in `wp-config.php`:

| Constant | Default | Meaning |
| --- | --- | --- |
| `WP_HEALTH_ENDPOINT_TOKEN` | *(none)* | Shared secret for detailed output. Falls back to the `wp_health_endpoint_token` option. |
| `WP_HEALTH_ENDPOINT_CACHE_TTL` | `5` | Seconds to cache the readiness result; `0` disables the cache. |
| `WP_HEALTH_ENDPOINT_CRON_WARN` | `900` | WP-Cron lag (seconds) that produces a warning; `0` disables. |
| `WP_HEALTH_ENDPOINT_CRON_FAIL` | `0` | WP-Cron lag (seconds) that fails readiness; `0` never fails. |
| `WP_HEALTH_ENDPOINT_DISK_WARN` | `1073741824` (1 GiB) | Free bytes below which `disk` warns; `0` disables. |
| `WP_HEALTH_ENDPOINT_DISK_FAIL` | `104857600` (100 MiB) | Free bytes below which `disk` fails; `0` disables. |

```php
define( 'WP_HEALTH_ENDPOINT_TOKEN', 'a-long-random-string' );
define( 'WP_HEALTH_ENDPOINT_CRON_FAIL', 3600 ); // Take the node out if cron is an hour behind.
```

or `wp option update wp_health_endpoint_token "$(openssl rand -hex 24)"`.
The `wp_health_endpoint_config` filter receives and returns the same settings
as an array (`token`, `cache_ttl`, `cron_warn_after`, `cron_fail_after`,
`disk_warn_below`, `disk_fail_below`).

## Custom checks

```php
add_filter( 'wp_health_endpoint_checks', function ( array $checks ) {
	$checks['search'] = function () {
		$response = wp_remote_get( 'http://192.0.2.10:9200/_cluster/health', array( 'timeout' => 2 ) );
		if ( is_wp_error( $response ) ) {
			return array( 'status' => 'fail', 'message' => $response->get_error_message() );
		}
		return 200 === wp_remote_retrieve_response_code( $response );
	};

	unset( $checks['disk'] ); // Remove a default check.

	return $checks;
} );
```

A check returns `true`/`false`, a status string (`pass`, `warn`, `fail`,
`skip`), an array with `status`, `message` and `data` (scalars only), or a
`\WpHealthEndpoint\CheckResult`; it may also be an object implementing
`\WpHealthEndpoint\Check`. An exception fails that check only. Keep checks
fast and give remote calls a short timeout: probes usually time out after one
to a few seconds.

## Examples

Kubernetes:

```yaml
readinessProbe:
  httpGet:
    path: /wp-json/health/v1/ready
    port: 8080
  periodSeconds: 10
  timeoutSeconds: 3
  failureThreshold: 3
livenessProbe:
  httpGet:
    path: /wp-json/health/v1/live
    port: 8080
  periodSeconds: 20
  timeoutSeconds: 5
  failureThreshold: 15   # survive a few minutes of maintenance mode during updates
```

HAProxy:

```
backend wordpress
    option httpchk GET /wp-json/health/v1/ready
    http-check expect status 200
    server web1 192.0.2.11:80 check inter 5s
```

Uptime monitor with details (the token stays on your monitoring side):

```sh
curl -fsS -H "X-Health-Token: $TOKEN" https://example.com/wp-json/health/v1/ready | jq .
```

## Limitations

* **Database down**: WordPress cannot boot without its database and answers
  `500` ("Error establishing a database connection") before any plugin runs,
  so both endpoints fail with that core response, not with this plugin's JSON.
  The `database` check catches connections that break after boot.
* **Maintenance mode**: while a fresh `.maintenance` file exists, WordPress
  answers every request with its own `503` page before plugins load, so
  `/live` fails too for the duration of an update. Size the liveness
  `failureThreshold` accordingly (see the example above).
* **Page caches and CDNs** must not cache `/wp-json/health/` (responses send
  `Cache-Control: no-store`, but check your proxy rules), and security plugins
  that block the REST API for anonymous users will block these routes too.
* **Liveness is shallow by design**: it proves that PHP and WordPress answer,
  nothing more. Restarting a container rarely fixes a database or cache outage.
* The result cache is a transient, stored in the options table when there is
  no persistent object cache. With the default 5 seconds that is at most one
  small write per 5 seconds; set `WP_HEALTH_ENDPOINT_CACHE_TTL` to `0` to
  disable it.
* On multisite each site answers for itself; network-wide checks are not covered.

## Development

See [CONTRIBUTING.md](CONTRIBUTING.md). WPCS, PHPStan, unit tests (Brain
Monkey), integration tests inside the WordPress test suite and an HTTP smoke
test of the built zip all run in GitHub Actions.

## License

GPL-2.0-or-later, see [LICENSE](LICENSE).
