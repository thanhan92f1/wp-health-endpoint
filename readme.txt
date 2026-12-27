=== Health Check Endpoints ===
Contributors: thanhan92f1
Tags: health check, monitoring, kubernetes, load balancer, uptime
Requires at least: 6.3
Tested up to: 7.2
Requires PHP: 8.2
Stable tag: 0.1.0
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Liveness and readiness REST endpoints that answer 200 or 503, for load balancers, Kubernetes probes and uptime monitors.

== Description ==

Pointing a load balancer or a Kubernetes probe at the home page tells you little: it may be served from a cache, it is slow, and it says nothing about the database or the object cache. This plugin adds two small REST endpoints that are made for machines.

* `GET /wp-json/health/v1/live` answers `200` whenever PHP and WordPress respond.
* `GET /wp-json/health/v1/ready` runs a few fast checks and answers `200` when the site can take traffic (status `pass` or `warn`) and `503` when it cannot (status `fail`).

Readiness checks:

* **database**: a `SELECT 1` round trip through `$wpdb`.
* **object_cache**: writes a random value to the persistent object cache (Redis, Memcached, ...) and reads it back; skipped when there is no object-cache drop-in.
* **cron**: warns when scheduled WP-Cron events are more than 15 minutes late (configurable, can also fail).
* **disk**: free space and writability of the uploads directory; warns below 1 GiB, fails below 100 MiB.
* **maintenance**: fails while WordPress is in maintenance mode.
* Your own checks through the `wp_health_endpoint_checks` filter.

Anonymous callers only see `{"status":"pass"}`. Send the shared token in an `X-Health-Token` (or `Authorization: Bearer`) header, or be logged in as an administrator, to see every check with its message and timing.

The readiness result is cached for 5 seconds, so a fleet of probes cannot multiply the load on your database. There is no settings screen: configure it with constants in `wp-config.php`.

== Installation ==

1. Download the zip from the GitHub releases page and upload it under Plugins > Add New > Upload Plugin, or run `wp plugin install wp-health-endpoint-0.1.0.zip --activate`.
2. Optionally set a token for detailed output in `wp-config.php`: `define( 'WP_HEALTH_ENDPOINT_TOKEN', 'a-long-random-string' );`
3. Point your probes at `/wp-json/health/v1/ready` (or `/?rest_route=/health/v1/ready` without pretty permalinks).

== Frequently Asked Questions ==

= Which settings exist? =

All optional, as constants in `wp-config.php`:

* `WP_HEALTH_ENDPOINT_TOKEN`: shared secret for detailed output (or the `wp_health_endpoint_token` option).
* `WP_HEALTH_ENDPOINT_CACHE_TTL`: seconds to cache the readiness result, default 5, 0 disables.
* `WP_HEALTH_ENDPOINT_CRON_WARN`: WP-Cron lag in seconds that produces a warning, default 900.
* `WP_HEALTH_ENDPOINT_CRON_FAIL`: WP-Cron lag in seconds that fails readiness, default 0 (never).
* `WP_HEALTH_ENDPOINT_DISK_WARN`: free bytes below which the disk check warns, default 1073741824.
* `WP_HEALTH_ENDPOINT_DISK_FAIL`: free bytes below which the disk check fails, default 104857600.

The `wp_health_endpoint_config` filter receives and returns the same settings as an array.

= How do I add my own check? =

    add_filter( 'wp_health_endpoint_checks', function ( $checks ) {
        $checks['queue'] = function () {
            return my_queue_is_reachable()
                ? true
                : array( 'status' => 'fail', 'message' => 'Queue unreachable' );
        };
        return $checks;
    } );

A check may return `true`/`false`, a status string (`pass`, `warn`, `fail`, `skip`), an array with `status`, `message` and `data`, or a `\WpHealthEndpoint\CheckResult`. Exceptions fail that check only. Unset a key to remove a default check.

= What happens when the database is down? =

WordPress cannot start without its database, so it answers `500` ("Error establishing a database connection") before any plugin runs. Probes treat that as a failure, which is what you want for readiness.

= What about maintenance mode? =

While a fresh `.maintenance` file exists (during updates), WordPress answers every request with a `503` page before plugins load, so both endpoints return `503` for that time. If you use `/live` as a Kubernetes liveness probe, give it a `failureThreshold` that covers an update, or your pods may be restarted mid-update.

= Is it safe to expose publicly? =

Anonymous responses contain only the overall status, cannot bypass the result cache and do not change data. Detailed output (timings, free space, error messages) requires the token or an administrator session.

== Changelog ==

= 0.1.0 =
* First release: liveness and readiness endpoints, database, object cache, WP-Cron, disk and maintenance checks, custom checks, token-protected details, result caching.
