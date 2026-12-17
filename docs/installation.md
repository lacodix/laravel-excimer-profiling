---
title: Installation
weight: 3
---

## Install the package

Install the package as a runtime dependency if you want to use it in production:

```bash
composer require lacodix/laravel-excimer-profiling
```

Laravel package discovery loads the service provider. Do not separately add the profiling middleware to the global or route middleware stack. If your application deliberately disables package discovery, register `Lacodix\LaravelExcimerProfiling\ExcimerProfilingServiceProvider` in `bootstrap/providers.php`.

## Configure the application

Profiling is disabled by default. Set `APP_PROFILING=true` only in environments where operators should be able to start a capture. If the variable is unset or `false`, the package registers neither the middleware nor `profiling:excimer`. You can optionally publish the config file:

```bash
php artisan vendor:publish --tag=excimer-profiling-config
```

| Key | Default | Description |
| --- | --- | --- |
| `excimer-profiling.enabled` | `false` | Reads `APP_PROFILING` by default. Set `enabled` to the boolean `false` in `config/excimer-profiling.php` to opt out regardless of the environment. |
| `excimer-profiling.disk` | `local` | Name of a writable private disk from `config/filesystems.php`. |
| `excimer-profiling.path` | `excimer` | Directory relative to the selected disk's root. The package appends a directory for each run ID. |

For example, set `'disk' => 'diagnostics'` and `'path' => 'http/profiles'` to write to `http/profiles/<run-id>/` on a private disk named `diagnostics`. The defaults resolve to `storage/app/excimer/` when the `local` disk is rooted at `storage/app`, or to `storage/app/private/excimer/` when it is rooted at `storage/app/private`. Do not use a public disk or a directory exposed by a web server or public storage link. For production diagnostics, prefer a dedicated local disk with `serve` disabled so the Laravel filesystem does not serve the profiles, even through temporary URLs.

Enabling registration does not record any requests until a matching Artisan grant exists. Refresh Laravel's config cache using the normal deployment procedure after changing these settings if your app caches config, and reload persistent HTTP workers as needed. This is not necessary when starting or stopping a capture. Disabling registration does not delete a still-valid cache grant; use `--off` before disabling registration if you want to revoke it immediately.

## Middleware order

The provider inserts the profiler immediately after the global `TrustProxies` middleware (including application subclasses), so it uses Laravel's resolved client IP and can sample the remaining global and route middleware. If there are multiple proxy middleware entries, it runs after the last one. If there is no such global middleware, it runs first. The package does not reorder the application's middleware or change which proxies are trusted. Middleware already before the profiler is not sampled on entry.

## Check the runtime

1. [Install and load Excimer](installing-excimer.md) in the PHP runtime serving web traffic.
2. Confirm `php artisan profiling:excimer --help` works in the target application.
3. With the CLI and web processes on the same cache, [activate a short scope](basic-usage/capture.md), make a synthetic HTTP request, and look for the file under `<path>/<run-id>/` on the configured disk. Repeat on each deployment whose configuration differs.

For IP matching, Laravel's existing trusted-proxy settings decide which IP the application sees. The package does not trust or parse forwarded headers independently. Do not broaden proxy trust to make a capture match; verify the ingress and use the IP the application already resolves.
