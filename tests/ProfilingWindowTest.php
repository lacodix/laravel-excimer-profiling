<?php

declare(strict_types=1);

namespace Lacodix\LaravelExcimerProfiling\Tests;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Lacodix\LaravelExcimerProfiling\Support\ExcimerWindow;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Console\Command\Command;

final class ProfilingWindowTest extends TestCase
{
    #[DataProvider('pathScopes')]
    public function test_cli_grants_match_exact_paths_prefixes_and_combined_scopes(array $scope, array $matched): void
    {
        $this->bootApplication(enabled: true);

        $run = $this->grant($scope);
        foreach ([
            ['192.0.2.23', '/api/v2/items'],
            ['192.0.2.42', '/api/v2/items'],
            ['192.0.2.23', '/api/v2/items/123'],
            ['192.0.2.23', '/api/v2/items/'],
            ['192.0.2.23', '/api/v2/'],
            ['192.0.2.23', '/api/v2'],
            ['192.0.2.23', '/api/v20/items'],
        ] as $index => [$ip, $path]) {
            self::assertSame(in_array($index, $matched, true) ? $run : null, ExcimerWindow::matchingRun($ip, $path));
        }
    }

    public static function pathScopes(): array
    {
        return [
            'exact path' => [['--path' => '/api/v2/items'], [0, 1]],
            'prefix' => [['--path' => '/api/v2/*'], [0, 1, 2, 3, 4]],
            'IP and prefix' => [['ip' => '192.0.2.23', '--path' => '/api/v2/*'], [0, 2, 3, 4]],
        ];
    }

    public function test_latest_match_wins_and_expiry_and_off_affect_only_their_own_scope(): void
    {
        $this->bootApplication(enabled: true);
        Carbon::setTestNow('2026-01-01 12:00:00 UTC');

        $ip = ['ip' => '2001:0db8:0:0:0:0:0:23'];
        $path = ['--path' => '/api/v2/*'];
        $ipRun = $this->grant($ip);
        $pathRun = $this->grant($path);
        $combinedRun = $this->grant($ip + $path + ['--minutes' => '1']);
        self::assertSame($combinedRun, ExcimerWindow::matchingRun('2001:db8::23', '/api/v2/items'));
        self::assertSame($pathRun, ExcimerWindow::matchingRun('2001:db8::42', '/api/v2/items'));
        self::assertSame($ipRun, ExcimerWindow::matchingRun('2001:db8::23', '/other'));

        Carbon::setTestNow('2026-01-01 12:01:00 UTC');
        self::assertSame($pathRun, ExcimerWindow::matchingRun('2001:db8::23', '/api/v2/items'));

        $replacement = $this->grant($ip + $path);
        self::assertNotSame($combinedRun, $replacement);
        self::assertSame($replacement, ExcimerWindow::matchingRun('2001:db8::23', '/api/v2/items'));

        $this->revoke(['ip' => '2001:db8::23', '--minutes' => 'invalid'] + $path);
        self::assertSame($pathRun, ExcimerWindow::matchingRun('2001:db8::23', '/api/v2/items'));
        $this->revoke($path);
        self::assertSame($ipRun, ExcimerWindow::matchingRun('2001:db8::23', '/api/v2/items'));

        Carbon::setTestNow('2026-01-01 12:05:00 UTC');
        self::assertNull(ExcimerWindow::matchingRun('2001:db8::23', '/api/v2/items'));
    }

    public function test_legacy_cache_windows_are_ignored_and_left_to_expire(): void
    {
        $this->bootApplication(enabled: true);
        $legacy = ['|/items' => [
            'address' => null,
            'pattern' => '/items',
            'run' => 'e7dc050e-3668-44c8-bece-82a125a2e3bf',
            'expires' => now()->addMinute()->getTimestamp(),
        ]];
        Cache::put('excimer:windows', $legacy, 60);

        self::assertNull(ExcimerWindow::matchingRun('192.0.2.23', '/items'));
        $this->revoke(['--path' => '/items']);
        self::assertSame($legacy, Cache::get('excimer:windows'));
    }

    #[DataProvider('invalidScopes')]
    public function test_invalid_cli_input_leaves_no_grant(array $scope): void
    {
        $this->bootApplication(enabled: true);

        self::assertSame(Command::INVALID, $this->consoleKernel()->call('profiling:excimer', $scope));
        self::assertNull(ExcimerWindow::matchingRun('192.0.2.23', '/api/v2/items'));
    }

    public static function invalidScopes(): array
    {
        return [
            'no scope' => [[]],
            'off without scope' => [['--off' => true]],
            'CIDR' => [['ip' => '192.0.2.0/24', '--path' => '/api/v2/*']],
            'zero minutes' => [['ip' => '192.0.2.23', '--minutes' => '0']],
            'too many minutes' => [['ip' => '192.0.2.23', '--minutes' => '1441']],
            'fractional minutes' => [['ip' => '192.0.2.23', '--minutes' => '1.5']],
            'bare path' => [['ip' => '192.0.2.23', '--path' => null]],
            'empty path' => [['ip' => '192.0.2.23', '--path' => '']],
            'whole site' => [['ip' => '192.0.2.23', '--path' => '/*']],
            'relative path' => [['--path' => 'api/v2/items']],
            'full URL' => [['--path' => 'https://example.test/api/v2/items']],
            'query string' => [['--path' => '/api/v2/items?token=synthetic-secret']],
            'fragment' => [['--path' => '/api/v2/items#synthetic-secret']],
            'interior wildcard' => [['--path' => '/api/*/items']],
        ];
    }
}
