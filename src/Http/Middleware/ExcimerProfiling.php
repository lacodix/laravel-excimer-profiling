<?php

declare(strict_types=1);

namespace Lacodix\LaravelExcimerProfiling\Http\Middleware;

use Closure;
use ExcimerProfiler;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Lacodix\LaravelExcimerProfiling\Support\ExcimerWindow;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

final class ExcimerProfiling
{
    /** @param Closure(Request): Response $next */
    public function handle(Request $request, Closure $next): Response
    {
        if (extension_loaded('excimer')) {
            try {
                $this->start($request);
            } catch (Throwable) {
                $this->warn('Could not start Excimer request profiling.');
            }
        }

        return $next($request);
    }

    public function terminate(Request $request): void
    {
        $profiler = $request->attributes->get(self::class);
        if (! $profiler instanceof ExcimerProfiler) {
            return;
        }

        $path = $request->attributes->get(self::class . ':path');
        $request->attributes->remove(self::class);
        $request->attributes->remove(self::class . ':path');

        try {
            $profiler->stop();
            if (! is_string($path)) {
                return;
            }

            $data = $profiler->getLog()->getSpeedscopeData();
            $data['profiles'][0]['name'] = $this->profileName($request);

            $json = json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
            $disk = config()->string('excimer-profiling.disk');
            $directory = config()->string('excimer-profiling.path');
            if ($disk === '' || ! Storage::disk($disk)->put($directory . '/' . $path, $json, [
                'visibility' => 'private',
                'directory_visibility' => 'private',
            ])) {
                $this->warn('Could not store an Excimer request profile.');
            }
        } catch (Throwable) {
            $this->warn('Could not store an Excimer request profile.');
        }
    }

    private function profileName(Request $request): string
    {
        // Laravel can generate an OPTIONS route whose URI is the concrete request path.
        if ($request->isMethod('OPTIONS')) {
            return '(OPTIONS request)';
        }

        // Laravel 12's PHPDoc omits null for requests without a resolved route.
        /** @var Route|null $route */
        $route = $request->route();

        return $route instanceof Route ? $route->uri() : '(unmatched route)';
    }

    private function start(Request $request): void
    {
        $run = ExcimerWindow::matchingRun((string) $request->ip(), $request->getPathInfo());
        if ($run === null || ! Str::isUuid($run)) {
            return;
        }

        $path = $run . '/speedscope-' . Str::uuid() . '.json';
        $profiler = new ExcimerProfiler;
        $profiler->setPeriod(0.001);
        $profiler->setEventType(EXCIMER_REAL);
        $profiler->start();

        // Laravel may resolve a fresh middleware instance for termination.
        $request->attributes->set(self::class, $profiler);
        $request->attributes->set(self::class . ':path', $path);
    }

    private function warn(string $message): void
    {
        try {
            Log::warning($message);
        } catch (Throwable) {
            // A logging failure must leave the request unaffected.
        }
    }
}
