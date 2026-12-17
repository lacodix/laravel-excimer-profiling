# laravel-excimer-profiling

Profile selected Laravel HTTP requests with Excimer and open the results in Speedscope. Leave recording off during normal operation and start a short capture from Artisan when you need to diagnose a slow request or a multi-step workflow.

## Documentation

- [Requirements](docs/requirements.md)
- [Installation and configuration](docs/installation.md)
- [Installing the PHP extension](docs/installing-excimer.md)
- [Starting and stopping a capture](docs/basic-usage/capture.md)
- [Reading and retaining profiles](docs/basic-usage/profiles.md)
- [Replacing an existing integration](docs/upgrade.md)
- [Changelog](CHANGELOG.md)

## Installation

```bash
composer require lacodix/laravel-excimer-profiling
```

By default neither the middleware nor `profiling:excimer` is registered. To make on-demand profiling available in an environment, install [Excimer in the PHP web runtime](docs/installing-excimer.md), set `APP_PROFILING=true`, and refresh any cached Laravel config. This does not start a capture.

## Basic Usage

```bash
# Profile one client through an entire workflow.
php artisan profiling:excimer 192.0.2.23 --minutes=10

# Profile all clients on matching paths for two minutes.
php artisan profiling:excimer --path='/api/v2/*' --minutes=2

# Require both the client IP and path to match. Stop early with the same scope.
php artisan profiling:excimer 192.0.2.23 --path='/api/v2/*' --minutes=5
php artisan profiling:excimer 192.0.2.23 --path='/api/v2/*' --off
```

Each activation returns a run ID. By default, the package writes one private Speedscope file per recorded request under `excimer/<run-id>/` on Laravel's `local` disk. Both the disk and the directory are [configurable](docs/installation.md#configure-the-application). There is no public HTTP switch and no restart is needed to start or stop individual captures.

## Testing

```bash
composer install
composer test
```

Load Excimer in the test CLI to exercise native profile export. See [Contributing](docs/contribute.md) for running checks.

## License

The MIT License (MIT). See [LICENSE](LICENSE).
