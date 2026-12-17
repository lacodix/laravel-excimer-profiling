---
title: Contribute
weight: 8
---

Use a local PHP CLI matching the package requirements, with Excimer enabled to exercise native profile export:

```bash
composer install
composer test
composer analyse
```

The tests boot a standalone Laravel fixture with no external database or services. Also run the suite without Excimer to verify it remains optional. See the [extension installation guide](installing-excimer.md) for setup.
