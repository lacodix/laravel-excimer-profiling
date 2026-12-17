---
title: Read and Retain Profiles
weight: 2
---

Use the run ID printed by Artisan to find the profiles under `<path>/<run-id>/` on the [configured disk](../installation.md#configure-the-application). The default is `excimer/<run-id>/` on the `local` disk. Each matching HTTP request writes a private `speedscope-*.json` file after the response. The label uses the Laravel route template, or a fixed label for `OPTIONS` and requests without a resolved route. It does not include the concrete URL, query string or client IP. Stack frames still disclose implementation details such as class names and source paths.

Open the files in an approved local [Speedscope](https://github.com/jlfwong/speedscope) viewer. Do not publish the disk, add a web link to it or upload production traces to an unapproved service. Keep the directory out of general application backups unless you have an explicit policy for storing traces there. Remove exports after analysis according to your retention policy; expiring a profiling window does not clean up disk space.

Keep captures short and narrowly scoped. Excimer samples wall-clock time at a 1 ms interval. A request that has already started profiling can continue sampling until the profiling middleware terminates it, even after expiry or revocation. Long responses can produce large profiles, and a busy path can produce many files during one window. The package does not cap profile count or size.

Use the same care with access to the application cache and its backups. The cache stores path selectors and reversible representations of client IP selectors. An expired selector no longer matches but can remain in the shared cache entry until the next grant update or the last window in that entry expires.

## No profiles?

- Confirm the command is registered in the correct installation, the grant hasn't expired, and the request matches. For IP filters behind a proxy, check the IP resolved by Laravel.
- Confirm Artisan and the web process share the same persistent cache and prefix. In a multi-replica deployment the grant must be visible to the replica processing the request.
- Check the web SAPI for Excimer and its permission to write to the configured disk and directory. The CLI module check alone is not sufficient. Search the application logs for a profiling start or write warning.
- For a local disk, check the filesystem on the replica that processed the request. The package does not aggregate files between replicas.
