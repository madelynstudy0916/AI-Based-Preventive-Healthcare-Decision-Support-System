<?php

namespace Tests\Unit;

use Illuminate\Config\Repository;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Bootstrap\LoadConfiguration;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Tests\Support\ProcessOnlyTestEnvironment;

class ProcessOnlyTestEnvironmentTest extends TestCase
{
    public function test_loader_never_requests_environment_file_paths_and_uses_a_synthetic_test_key(): void
    {
        $app = new EnvironmentFileAccessProbe(dirname(__DIR__, 2));
        $app->instance('config', new Repository);
        $app->bind('db', static fn () => throw new RuntimeException('A database must not be resolved.'));

        (new ProcessOnlyTestEnvironment)->bootstrap($app);
        $app['events']->dispatch('bootstrapped: '.LoadConfiguration::class, [$app]);

        $this->assertSame('base64:'.base64_encode(str_repeat('n', 32)), $app['config']->get('app.key'));
        $this->assertFalse($app->resolved('db'));
    }

    public function test_cached_configuration_is_rejected_before_loading_environment_files(): void
    {
        $app = new EnvironmentFileAccessProbe(dirname(__DIR__, 2));
        $app->cached = true;
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('require uncached testing configuration');
        (new ProcessOnlyTestEnvironment)->bootstrap($app);
    }

    #[DataProvider('unsafeProcesses')]
    public function test_non_test_and_cached_processes_fail_closed(mixed $environment, bool $cached): void
    {
        $this->expectException(RuntimeException::class);
        ProcessOnlyTestEnvironment::assertTestProcess($environment, $cached);
    }

    public static function unsafeProcesses(): array
    {
        return [['production', false], ['local', false], [null, false], ['testing', true]];
    }
}

class EnvironmentFileAccessProbe extends Application
{
    public bool $cached = false;

    public function configurationIsCached()
    {
        return $this->cached;
    }

    public function environmentPath()
    {
        throw new RuntimeException('Environment paths must never be requested.');
    }

    public function environmentFile()
    {
        throw new RuntimeException('Environment filenames must never be requested.');
    }
}
