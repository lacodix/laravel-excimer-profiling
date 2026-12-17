---
title: Installing Excimer
weight: 4
---

Excimer is a native PHP extension, separate from the Laravel Composer package. Install it for the PHP binary and SAPI that serve your HTTP requests. An extension loaded by the CLI does not prove that PHP-FPM loads it.

## Debian or Ubuntu packages

Use the Excimer package built for your web runtime's PHP version. If your distribution's default PHP is the one serving the app, the [upstream instructions](https://www.mediawiki.org/wiki/Excimer#Linux_package_manager) use:

```bash
sudo apt-get update
sudo apt-get install php-excimer
```

For a versioned PHP installation, use the matching package from the repository that supplies that PHP build, for example `php8.4-excimer` if available. Reload the appropriate PHP-FPM service after changing its module configuration.

## Docker

Install Excimer in the **final web runtime image** and rebuild and roll out that image. A Sail or CI Dockerfile alone doesn't affect production. Match the method to how the image supplies PHP:

- **Distro-packaged PHP** (including Ubuntu-based Sail images): install the matching distro package, for example `php8.4-excimer` in the `apt-get install` list of an image using the same PHP 8.4 package repository. Do not install a distro PHP package alongside a separately compiled PHP runtime.
- **Official `php:*` images**: use a supported native extension installation method for that image. For example, on a Debian-based `php:8.4-fpm` image with PECL available, the following installs a legacy PECL release and enables it in the image's PHP configuration:

  ```dockerfile
  FROM php:8.4-fpm
  RUN pecl install excimer-1.2.6 \
      && docker-php-ext-enable excimer
  ```

  Treat this as a build example, not a dependency pin for all platforms. Upstream now distributes new releases via [PIE](https://www.mediawiki.org/wiki/Excimer#PIE) (`pie install wikimedia/excimer`) rather than PECL. When using PIE or [building from source](https://www.mediawiki.org/wiki/Excimer#Build_from_source), use an approved, pinned release and the build tools for the image's PHP ABI. Ensure `extension=excimer.so` is loaded from the final image's PHP configuration, without enabling it twice.

## Verify in the web runtime

```bash
php --ri excimer
```

That command checks **CLI PHP only**. In the actual FPM runtime, inspect its loaded PHP configuration (for example with the image's `php-fpm -i` binary) and verify that the FPM pool serving your app uses that configuration. For an end-to-end check, activate a short capture and send a matching HTTP request; verify a Speedscope file appears. Don't expose a public `phpinfo()` endpoint.

If Excimer is absent in the web runtime, requests still work and do not produce profiles. If it's absent in CLI, Artisan can still set or revoke cache grants: the command cannot tell which extensions FPM loads.
