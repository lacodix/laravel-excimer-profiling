<?php

declare(strict_types=1);

namespace Lacodix\LaravelExcimerProfiling\Tests;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Lacodix\LaravelExcimerProfiling\Support\ExcimerWindow;

final class HttpProfilingTest extends TestCase
{
    public function test_requests_stay_available_and_cli_can_grant_and_revoke_without_excimer(): void
    {
        if (extension_loaded('excimer')) {
            self::markTestSkipped('Requires a PHP runtime without Excimer.');
        }

        $this->bootApplication(enabled: true);
        Route::get('/items/{item}', static fn (): string => 'ok');
        $scope = ['--path' => '/items/private-item'];
        $run = $this->grant($scope, expectedOutput: 'Excimer is unavailable in CLI.');
        self::assertSame($run, ExcimerWindow::matchingRun('192.0.2.23', '/items/private-item'));

        self::assertSame('ok', $this->request('/items/private-item')->getContent());
        self::assertSame([], Storage::disk('local')->allFiles());

        $this->revoke($scope);
        self::assertStringContainsString('Excimer profiling is off for this scope.', $this->consoleKernel()->output());
        self::assertNull(ExcimerWindow::matchingRun('192.0.2.23', '/items/private-item'));
        self::assertSame('ok', $this->request('/items/private-item')->getContent());
    }

    public function test_global_middleware_writes_private_native_samples_only_for_the_resolved_client(): void
    {
        $this->requireExcimer();
        $this->bootApplication(enabled: true, trustedProxies: ['192.0.2.1']);
        Route::get('/items/{item}', self::sampledRoute(...));

        $disk = Storage::disk('local');
        $url = '/items/private-item?token=synthetic-secret';
        self::assertSame('ok', $this->request($url)->getContent());
        self::assertSame([], $disk->allFiles());

        $scope = ['ip' => '192.0.2.23', '--path' => '/items/*'];
        $run = $this->grant($scope);
        self::assertSame('ok', $this->request($url, '192.0.2.42', '192.0.2.23')->getContent());
        self::assertSame([], $disk->allFiles());

        self::assertSame('ok', $this->request($url, '192.0.2.1', '192.0.2.23')->getContent());
        $files = $disk->allFiles();
        self::assertCount(1, $files);
        self::assertMatchesRegularExpression('~^excimer/' . $run . '/speedscope-[a-f0-9-]{36}\.json$~', $files[0]);
        self::assertSame('private', $disk->getVisibility($files[0]));
        $json = $disk->get($files[0]);
        self::assertIsString($json);
        $data = json_decode($json, true, flags: JSON_THROW_ON_ERROR);
        self::assertSame('Excimer', $data['exporter']);
        self::assertSame('items/{item}', $data['profiles'][0]['name']);
        self::assertSame('sampled', $data['profiles'][0]['type']);
        self::assertNotEmpty($data['profiles'][0]['samples']);
        self::assertNotEmpty($data['shared']['frames']);
        foreach (['private-item', 'synthetic-secret', '192.0.2.23'] as $privateValue) {
            self::assertStringNotContainsString($privateValue, $json);
        }

        $this->revoke($scope);
        self::assertSame('ok', $this->request($url)->getContent());
        self::assertSame($files, $disk->allFiles());
    }

    public function test_implicit_options_profiles_use_a_fixed_label(): void
    {
        $this->requireExcimer();
        $this->bootApplication(enabled: true);
        Route::get('/items/{item}', self::sampledRoute(...));

        $run = $this->grant(['--path' => '/items/*']);
        $response = $this->request('/items/example-item', method: 'OPTIONS');
        self::assertSame(200, $response->getStatusCode());
        self::assertStringContainsString('GET', (string) $response->headers->get('Allow'));

        $disk = Storage::disk('local');
        $files = $disk->files('excimer/' . $run);
        self::assertCount(1, $files);
        $json = $disk->get($files[0]);
        self::assertIsString($json);
        $data = json_decode($json, true, flags: JSON_THROW_ON_ERROR);
        self::assertSame('(OPTIONS request)', $data['profiles'][0]['name']);
        self::assertStringNotContainsString('example-item', $json);
    }

    public function test_profiles_are_written_privately_to_the_configured_disk_and_path(): void
    {
        $this->requireExcimer();
        $this->bootApplication(enabled: true);
        Route::get('/items/{item}', self::sampledRoute(...));

        config()->set([
            'filesystems.disks.diagnostics' => [
                'driver' => 'local',
                'root' => $this->app->storagePath('diagnostics'),
                'directory_visibility' => 'public',
            ],
            'excimer-profiling.disk' => 'diagnostics',
            'excimer-profiling.path' => 'http/profiles',
        ]);

        $run = $this->grant(['--path' => '/items/private-item']);
        self::assertSame('ok', $this->request('/items/private-item')->getContent());

        $disk = Storage::disk('diagnostics');
        $files = $disk->allFiles();
        self::assertCount(1, $files);
        self::assertMatchesRegularExpression('~^http/profiles/' . $run . '/speedscope-[a-f0-9-]{36}\.json$~', $files[0]);
        self::assertSame('private', $disk->getVisibility($files[0]));
        $permissions = fileperms($disk->path(dirname($files[0])));
        self::assertIsInt($permissions);
        self::assertSame(0700, $permissions & 0777);
        self::assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_global_middleware_records_one_profile_per_request_and_falls_back_to_an_older_grant(): void
    {
        $this->requireExcimer();
        $this->bootApplication(enabled: true);
        Carbon::setTestNow('2026-01-01 12:00:00 UTC');
        Route::get('/items/{item}', self::sampledRoute(...));

        $disk = Storage::disk('local');
        $prefixRun = $this->grant(['--path' => '/items/*']);
        $exactRun = $this->grant(['--path' => '/items/private-item', '--minutes' => '1']);
        self::assertSame(200, $this->request('/items/private-item?token=synthetic-secret')->getStatusCode());
        self::assertCount(1, $disk->allFiles());
        self::assertCount(1, $disk->files('excimer/' . $exactRun));

        Carbon::setTestNow('2026-01-01 12:01:00 UTC');
        self::assertSame(200, $this->request('/items/private-item')->getStatusCode());
        self::assertCount(2, $disk->allFiles());
        self::assertCount(1, $disk->files('excimer/' . $prefixRun));

        $unmatchedRun = $this->grant(['--path' => '/missing/*']);
        self::assertSame(404, $this->request('/missing/private-item')->getStatusCode());
        $unmatched = $disk->files('excimer/' . $unmatchedRun);
        self::assertCount(1, $unmatched);
        $json = $disk->get($unmatched[0]);
        self::assertIsString($json);
        $data = json_decode($json, true, flags: JSON_THROW_ON_ERROR);
        self::assertSame('(unmatched route)', $data['profiles'][0]['name']);
        self::assertStringNotContainsString('private-item', $json);
    }

    private function requireExcimer(): void
    {
        if (! extension_loaded('excimer')) {
            self::markTestSkipped('Requires the native Excimer extension.');
        }
    }

    private static function sampledRoute(): string
    {
        $until = hrtime(true) + 25_000_000;
        do {
            usleep(1_000);
        } while (hrtime(true) < $until);

        return 'ok';
    }
}
