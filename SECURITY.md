# Security Policy

## Supported versions

Only the latest released minor version receives security fixes.

## Reporting a vulnerability

Please do **not** open a public issue for security problems.

Report it privately through GitHub's
[private vulnerability reporting](https://github.com/thanhan92f1/wp-health-endpoint/security/advisories/new)
("Security" tab -> "Report a vulnerability"). You should get a first answer within
7 days. Once a fix is available a security advisory will be published and you will
be credited unless you prefer otherwise.

The endpoints are public by design, so the following are in scope: detailed
output (versions, paths, timings, error messages) leaking to anonymous callers,
token comparison weaknesses, ways to make an anonymous request bypass the result
cache and load the database, and anything that lets a request change data.
