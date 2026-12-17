---
title: Introduction
weight: 1
---

Laravel Excimer Profiling records PHP stack samples for selected HTTP requests. Use it for a single endpoint or for a whole browser workflow across several routes.

The package registers no profiling middleware or CLI command by default. Once enabled in the application, only a time-limited, server-side Artisan grant can start recording. Visitors cannot activate it via a URL, header, or cookie.

Start with [Requirements](requirements.md) and [Installation](installation.md), then follow the [capture examples](basic-usage/capture.md).
