---
title: Requirements
weight: 2
---

- PHP 8.4 or newer in the 8.x series and a Laravel 12 or 13 application using Laravel's Foundation HTTP kernel. Standalone Illuminate components and replacement kernels that do not extend it are not supported.
- The native [Excimer](https://www.mediawiki.org/wiki/Excimer) extension loaded by the PHP process that serves HTTP requests. The extension isn't required to install the Composer package or run the application without recording.
- A persistent Laravel cache with atomic lock support, shared by Artisan and the HTTP workers of the same installation. `array` cannot share a capture between processes. Use a distinct cache namespace for each application or environment.
- A writable private [filesystem disk and directory](installation.md#configure-the-application), outside the document root and any public storage link. With a local disk and multiple HTTP replicas, collect the files from the replicas that served the requests.

The package does not need a database migration, frontend bundle, public endpoint or scheduler entry. It profiles HTTP requests, not queue jobs, Horizon workers, or scheduled commands.

When registration is enabled and Excimer is loaded, the middleware reads the cache on each HTTP request even if no capture is active. Set bounded connection and read timeouts for a remote cache. A cache exception does not stop the request, but a slow or unreachable cache can add latency before the middleware can continue.
