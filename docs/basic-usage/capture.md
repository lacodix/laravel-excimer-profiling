---
title: Start and Stop a Capture
weight: 1
---

Run the command in the target application's Artisan environment. The command modifies the application cache, not the PHP configuration. It does not start a separate worker or restart PHP.

| Option | Description |
| --- | --- |
| `ip` | Optional positional argument: one IPv4 or IPv6 client address, as resolved by Laravel. CIDR ranges are not accepted. |
| `--path=PATH` | Optional literal HTTP path or prefix ending in `*`; quote patterns so the shell does not expand them. |
| `--minutes=MINUTES` | Whole minutes from 1 to 1440; defaults to 5. |
| `--off` | Revoke the grant for exactly the given IP, path or combination. |

At least one selector is required. With both, **both** must match. A path-only grant matches all clients making requests to that path; choose a short duration on busy endpoints. An IP-only grant may also match multiple users sharing a NAT or VPN address. `/*` is not accepted as a selector.

## Profile one client

```bash
php artisan profiling:excimer 192.0.2.23 --minutes=10
php artisan profiling:excimer 192.0.2.23 --off
```

Use the same IP in each participating deployment if a browser workflow crosses several Laravel apps. Server-to-server requests may have a different source IP.

## Profile a path

```bash
php artisan profiling:excimer --path='/api/v2/items' --minutes=2
php artisan profiling:excimer --path='/api/v2/*' --minutes=2
php artisan profiling:excimer --path='/api/v2/items' --off
php artisan profiling:excimer --path='/api/v2/*' --off
```

The comparison is case-sensitive and uses the request path, without the hostname or query string. It is not a Laravel route name or a regular expression. `/api/v2/*` matches paths starting with `/api/v2/`, but not `/api/v2` or `/api/v20/items`. `/api/v2/items` is exact; it also matches `/api/v2/items?page=2`, but not `/api/v2/items/123`.

## Combine IP and path

```bash
php artisan profiling:excimer 192.0.2.23 --path='/api/v2/*' --minutes=5
php artisan profiling:excimer 192.0.2.23 --path='/api/v2/*' --off
```

Both selectors must be supplied again to revoke this grant. Revoking the combination does not revoke an independent IP-only or path-only grant. When multiple grants match, only the most recently activated matching grant records that request. A new activation of an existing scope replaces its run ID and expiry.

Grant expiry and `--off` stop future requests from starting a profile. They do not interrupt a request already being profiled or delete an existing file.
