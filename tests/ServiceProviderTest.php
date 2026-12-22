<?php

declare(strict_types=1);

namespace NineRadius\Laravel\Tests;

use NineRadius\Laravel\Events\EventMap;
use NineRadius\Laravel\Events\SessionStarted;
use NineRadius\Laravel\Facades\Radius;
use NineRadius\Laravel\Outbox;
use NineRadius\Model\Subscriber;
use NineRadius\Outbox\OutboxStore;
use NineRadius\RadiusClient;

final class ServiceProviderTest extends TestCase
{
    public function testConfigIsMergedWithDefaults(): void
    {
        $this->assertSame('rsk_test_abc', config('nineradius.api_key'));
        $this->assertSame('radius_outbox', config('nineradius.outbox.table'));
        $this->assertSame('radius/webhook', config('nineradius.webhook.path'));
        $this->assertSame(25, config('nineradius.outbox.max_attempts'));
    }

    public function testClientIsASingletonAndTheFacadeUsesIt(): void
    {
        $a = $this->app->make(RadiusClient::class);
        $this->assertSame($a, $this->app->make(RadiusClient::class));
        $this->assertSame($a, $this->app->make('nineradius'));
        $this->assertSame($a, Radius::getFacadeRoot());
    }

    public function testFacadeCallGoesThroughSdkWithAuthAndUserAgent(): void
    {
        $http = $this->fakeHttp(new FakeHttp(FakeHttp::json(200, ['id' => 'sub_1', 'username' => 'u1', 'status' => 'active', 'profile_id' => 'prf_1', 'version' => 3])));
        $sub = Radius::subscribers()->get(RadiusClient::extId('C1'));
        $this->assertInstanceOf(Subscriber::class, $sub);
        $this->assertSame('"v3"', $sub->etag);
        $r = $http->requests[0];
        $this->assertSame('https://radius.test/v1/subscribers/ext:C1', (string) $r->getUri());
        $this->assertSame('Bearer rsk_test_abc', $r->getHeaderLine('Authorization'));
        $this->assertStringStartsWith('erp/1 9radius-sdk-php/', $r->getHeaderLine('User-Agent'));
    }

    public function testFacadeExposesTheNewResources(): void
    {
        $http = $this->fakeHttp(new FakeHttp(
            FakeHttp::json(200, ['id' => 'sub_1', 'username' => 'u1', 'status' => 'active', 'profile_id' => 'prf_1', 'line_lock_mode' => 'learn']),
            FakeHttp::json(200, ['id' => 'sub_1', 'username' => 'u1', 'status' => 'active', 'profile_id' => 'prf_1', 'framed_routes' => [['prefix' => '203.0.113.8/29']]]),
            FakeHttp::json(200, ['data' => [['id' => 'vb_1', 'name' => 'Eid', 'quantity' => 10]], 'next_cursor' => null]),
            FakeHttp::json(200, ['data' => [['id' => 'lex_01', 'name' => 'siem', 'transport' => 'udp', 'format' => 'json', 'events' => ['auth.accept']]]]),
            FakeHttp::json(200, ['data' => [['id' => 'rrp_01', 'status' => 'queued']]])
        ));
        $this->assertSame('learn', Radius::subscribers()->learnLine('sub_1')->lineLockMode);
        $this->assertSame('203.0.113.8/29', Radius::subscribers()->setFramedRoutes('sub_1', [['prefix' => '203.0.113.8/29']])->framedRoutes[0]->prefix);
        $this->assertSame('vb_1', Radius::vouchers()->batches()->data[0]->id);
        $this->assertSame('lex_01', Radius::logExports()->list()[0]->id);
        $this->assertSame('rrp_01', Radius::regulatorReports()->list()[0]->id);
        $paths = array_map(static fn ($r): string => $r->getMethod() . ' ' . $r->getUri()->getPath(), $http->requests);
        $this->assertSame([
            'PATCH /v1/subscribers/sub_1',
            'PUT /v1/subscribers/sub_1/framed-routes',
            'GET /v1/voucher-batches',
            'GET /v1/log-exports',
            'GET /v1/regulator-reports',
        ], $paths);
    }

    public function testRetryConfigIsApplied(): void
    {
        $this->app['config']->set('nineradius.retry.max_attempts', 2);
        $http = $this->fakeHttp(new FakeHttp(FakeHttp::problem(503, 'unavailable')));
        try {
            Radius::profiles()->create(['code' => 'p', 'name' => 'P', 'bandwidth' => ['down_kbps' => 1, 'up_kbps' => 1]]);
            $this->fail('expected ApiException');
        } catch (\NineRadius\Exception\ApiException $e) {
            $this->assertSame(503, $e->status);
        }
        $this->assertCount(2, $http->requests);
        $this->assertSame($http->requests[0]->getHeaderLine('Idempotency-Key'), $http->requests[1]->getHeaderLine('Idempotency-Key'));
    }

    public function testTenantHeaderFromConfig(): void
    {
        $this->app['config']->set('nineradius.tenant_id', 'ten_9');
        $http = $this->fakeHttp(new FakeHttp(FakeHttp::json(200, ['data' => []])));
        Radius::tenants()->list();
        $this->assertSame('ten_9', $http->requests[0]->getHeaderLine('Tenant-Id'));
    }

    public function testMissingApiKeyFailsClearly(): void
    {
        $this->app['config']->set('nineradius.api_key', null);
        $this->app->forgetInstance(RadiusClient::class);
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('NINERADIUS_API_KEY');
        $this->app->make(RadiusClient::class);
    }

    public function testOutboxBindings(): void
    {
        $this->assertInstanceOf(OutboxStore::class, $this->app->make(OutboxStore::class));
        $this->assertInstanceOf(Outbox::class, $this->app->make(Outbox::class));
    }

    public function testEventMapOverridesAreValidated(): void
    {
        $this->assertSame(SessionStarted::class, EventMap::with([])['session.started']);
        $this->expectException(\InvalidArgumentException::class);
        EventMap::with(['session.started' => \stdClass::class]);
    }

    public function testConfigCanBePublished(): void
    {
        $target = config_path('nineradius.php');
        if (file_exists($target)) {
            unlink($target);
        }
        $this->artisan('vendor:publish', ['--tag' => 'nineradius-config'])->assertExitCode(0);
        $this->assertFileExists($target);
        unlink($target);
    }
}
