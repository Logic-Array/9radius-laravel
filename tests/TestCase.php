<?php

declare(strict_types=1);

namespace NineRadius\Laravel\Tests;

use Orchestra\Testbench\TestCase as Orchestra;
use NineRadius\Laravel\Facades\Radius;
use NineRadius\Laravel\NineRadiusServiceProvider;

abstract class TestCase extends Orchestra
{
    public const WEBHOOK_KEY = 'test-webhook-key-0123456789';

    /** @var FakeHttp|null */
    protected $http;

    protected function getPackageProviders($app)
    {
        return [NineRadiusServiceProvider::class];
    }

    protected function getPackageAliases($app)
    {
        return ['Radius' => Radius::class];
    }

    protected function getEnvironmentSetUp($app)
    {
        $app['config']->set('database.default', 'testing');
        $url = getenv('RS_LARAVEL_TEST_DB_URL'); // e.g. pgsql://user@127.0.0.1:5432/db
        $app['config']->set('database.connections.testing', is_string($url) && $url !== ''
            ? ['driver' => (string) parse_url($url, PHP_URL_SCHEME), 'url' => $url, 'prefix' => '']
            : ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']);
        $app['config']->set('nineradius.base_url', 'https://radius.test/v1');
        $app['config']->set('nineradius.api_key', 'rsk_test_abc');
        $app['config']->set('nineradius.user_agent', 'erp/1');
        $app['config']->set('nineradius.retry.base_delay', 0.001);
        $app['config']->set('nineradius.retry.max_delay', 0.001);
        $app['config']->set('nineradius.webhook.secrets', ['whsec_' . base64_encode(self::WEBHOOK_KEY)]);
    }

    /** Replaces Guzzle with a fake for the next resolve of the client. */
    protected function fakeHttp(FakeHttp $http): FakeHttp
    {
        $this->http = $http;
        $this->app->instance(NineRadiusServiceProvider::HTTP_CLIENT, $http);
        $this->app->forgetInstance(\NineRadius\RadiusClient::class);
        Radius::clearResolvedInstances();

        return $http;
    }
}
