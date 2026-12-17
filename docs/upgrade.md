---
title: Replacing an Existing Integration
weight: 6
---

Replace the previous profiler in a single application release. Do not register two implementations of `profiling:excimer` or two profiling middlewares. Install and lock a published version of `lacodix/laravel-excimer-profiling` in each application that needs profiling, even when replacing an implementation previously inherited from a shared library.

1. Remove the previous profiler's command, middleware and registration. If a shared library registered them, use a version of that library that no longer does so. Remove legacy configuration and disk definitions only if nothing else uses them.
2. Keep the native extension in the actual HTTP runtime. Preserve the application's trusted-proxy configuration and review it before using IP selectors.
3. Set `APP_PROFILING=true` only in deployments where operators should be able to profile requests. This registers the tools; recording still requires a separate timed grant in each application.

## Verify or roll back

Active windows do not transfer from the previous integration. Stop or let old grants expire before cutover, and issue new grants after deployment. Existing files remain where they are; new files go to `excimer/` on the `local` disk unless you [configure a different destination](installation.md#configure-the-application). After refreshing Laravel's config cache, verify the `profiling:excimer` command and a short capture with test traffic. To roll back, first revoke new grants, then restore the previous application lockfile and integration together. The native extension and saved profiles can remain in place.
