<?php

declare(strict_types=1);

namespace Lacodix\LaravelExcimerProfiling;

use Illuminate\Contracts\Http\Kernel as HttpKernelContract;
use Illuminate\Foundation\Http\Kernel as HttpKernel;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Support\ServiceProvider;
use Lacodix\LaravelExcimerProfiling\Console\Commands\ConfigureExcimerProfiling;
use Lacodix\LaravelExcimerProfiling\Http\Middleware\ExcimerProfiling;

final class ExcimerProfilingServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__ . '/../config/excimer-profiling.php', 'excimer-profiling');
    }

    public function boot(): void
    {
        $this->publishes([
            __DIR__ . '/../config/excimer-profiling.php' => config_path('excimer-profiling.php'),
        ], 'excimer-profiling-config');

        if (config('excimer-profiling.enabled') !== true) {
            return;
        }

        $this->callAfterResolving(HttpKernelContract::class, static function (HttpKernelContract $kernel): void {
            if (! $kernel instanceof HttpKernel) {
                return;
            }

            $stack = array_values($kernel->getGlobalMiddleware());
            if (in_array(ExcimerProfiling::class, $stack, true)) {
                return;
            }

            // Start as early as possible without reading the client IP before proxy resolution.
            $offset = 0;
            foreach ($stack as $index => $middleware) {
                if (is_a($middleware, TrustProxies::class, true)) {
                    $offset = $index + 1;
                }
            }

            array_splice($stack, $offset, 0, [ExcimerProfiling::class]);
            $kernel->setGlobalMiddleware($stack);
        });

        $this->commands([ConfigureExcimerProfiling::class]);
    }
}
