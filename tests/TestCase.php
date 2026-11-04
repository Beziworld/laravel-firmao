<?php

declare(strict_types=1);

namespace Beziworld\Firmao\Tests;

use Beziworld\Firmao\FirmaoServiceProvider;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Orchestra\Testbench\TestCase as Orchestra;

abstract class TestCase extends Orchestra
{
    public const string ORGANIZATION = 'acme';

    public const string LOGIN = 'api@acme.test';

    public const string PASSWORD = 'secret-password';

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
        Sleep::fake();
    }

    protected function getPackageProviders($app): array
    {
        return [FirmaoServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('firmao.connections.default', [
            'organization' => self::ORGANIZATION,
            'login' => self::LOGIN,
            'password' => self::PASSWORD,
        ]);
        $app['config']->set('firmao.retry_delay', 0);
        $app['config']->set('firmao.throttle', null);
        $app['config']->set('cache.default', 'array');
    }
}
