# wp-health-endpoint

A small WordPress plugin that gives load balancers, Kubernetes probes and
uptime monitors **real health endpoints**: they answer `200` when the site can
serve traffic and `503` when it cannot, instead of a page that happens to load.

> Status: under active development, first release coming soon.

## Why

People running WordPress behind load balancers or in Kubernetes keep asking
how to health-check it properly. Probing the home page or `wp-login.php` is
slow, cached, and kills pods during plugin updates (maintenance mode returns
503); a static `health.php` returns 200 even when the database is gone. See
for example:

* <https://github.com/bitnami/charts/issues/3019>
* <https://www.digitalocean.com/community/questions/how-to-get-health-checks-to-work-on-kubernetes-load-balancer>
* <https://kubernetes.io/docs/concepts/workloads/pods/probes/>

## License

GPL-2.0-or-later, see [LICENSE](LICENSE).
