---
title: Changelog
weight: 7
---

## 1.0.0

Released: 2026-12-17.

- Register the global profiler and `profiling:excimer` only when enabled via `APP_PROFILING` or package config. Start the profiler just after trusted-proxy resolution, or first if no global proxy middleware is configured.
- Activate temporary captures by exact IP address, literal path, path prefix or an IP-and-path combination. End a capture early with `--off`.
- Group private Speedscope files by run ID on a configurable disk and disk-relative path, defaulting to `excimer/` on `local`. Allow applications to run without the native extension.
- Document extension installation and [migration from application-specific integrations](upgrade.md).
