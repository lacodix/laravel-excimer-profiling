<?php

declare(strict_types=1);

namespace Lacodix\LaravelExcimerProfiling\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Str;
use Lacodix\LaravelExcimerProfiling\Support\ExcimerWindow;
use Throwable;

final class ConfigureExcimerProfiling extends Command
{
    protected $signature = 'profiling:excimer {ip? : Exact IPv4 or IPv6 client address}
        {--path= : Exact request path or prefix ending in *, e.g. /api/v2/*}
        {--minutes=5 : Duration in minutes (1-1440)}
        {--off : Stop profiling new requests for the given IP and/or path scope}';

    protected $description = 'Enable or disable temporary Excimer profiling by client IP, request path, or both';

    public function handle(): int
    {
        $ip = $this->argument('ip');
        $address = is_string($ip) ? ExcimerWindow::normalizeAddress($ip) : null;
        if ($ip !== null && $address === null) {
            $this->error('Provide one valid IPv4 or IPv6 address, not a network range.');

            return self::INVALID;
        }

        $path = $this->option('path');
        if ($this->input->hasParameterOption('--path', true) && (! is_string($path) || ! ExcimerWindow::validPath($path))) {
            $this->error('Provide an absolute path, optionally ending in *, such as /api/v2/*.');

            return self::INVALID;
        }
        if ($address === null && $path === null) {
            $this->error('Provide a client IP, --path, or both.');

            return self::INVALID;
        }

        $off = $this->option('off') === true;
        $minutes = 0;
        if (! $off) {
            $minutes = filter_var($this->option('minutes'), FILTER_VALIDATE_INT, [
                'options' => ['min_range' => 1, 'max_range' => 1440],
            ]);
            if ($minutes === false) {
                $this->error('Duration must be a whole number between 1 and 1440 minutes.');

                return self::INVALID;
            }
        }

        $run = $off ? null : (string) Str::uuid();
        try {
            $updated = ExcimerWindow::update($address, is_string($path) ? $path : null, $run, $minutes);
        } catch (LockTimeoutException) {
            $this->error('Excimer profiling windows are being updated by another process. Try again.');

            return self::FAILURE;
        } catch (Throwable) {
            $updated = false;
        }

        if (! $updated) {
            $this->error('Could not update the Excimer profiling window in the cache.');

            return self::FAILURE;
        }

        if ($off) {
            $this->info('Excimer profiling is off for this scope.');

            return self::SUCCESS;
        }

        if (! extension_loaded('excimer')) {
            $this->warn('Excimer is unavailable in CLI. Profiling requires Excimer in the HTTP PHP runtime.');
        }

        $this->info('Excimer profiling enabled for ' . $minutes . ' minute(s). Run: ' . $run);

        return self::SUCCESS;
    }
}
