<?php

declare(strict_types=1);

namespace NineRadius\Laravel\Tests;

use Illuminate\Support\Facades\Event;
use NineRadius\Laravel\Events\QuotaWarning;
use NineRadius\Laravel\Events\SessionStarted;
use NineRadius\Laravel\Events\WebhookReceived;
use NineRadius\Webhook\WebhookVerifier;

final class WebhookTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('migrate:fresh')->assertExitCode(0);
    }

    private static function body(string $type, string $id = 'evt_1'): string
    {
        return (string) json_encode([
            'specversion' => '1.0', 'id' => $id, 'type' => $type, 'source' => 'radius-server/api',
            'time' => '2026-12-18T10:00:00Z', 'tenantid' => 'ten_1', 'datacontenttype' => 'application/json',
            'data' => ['session_id' => 'ses_1', 'subscriber' => ['id' => 'sub_1', 'username' => 'u1', 'external_id' => 'CUST-1042']],
        ]);
    }

    /** @return array<string, string> server variables for the signed request */
    private static function signed(string $body, string $id = 'msg_1', ?string $key = null): array
    {
        $ts = time();

        return [
            'HTTP_WEBHOOK_ID' => $id,
            'HTTP_WEBHOOK_TIMESTAMP' => (string) $ts,
            'HTTP_WEBHOOK_SIGNATURE' => WebhookVerifier::sign($key ?? self::WEBHOOK_KEY, $id, $ts, $body),
            'CONTENT_TYPE' => 'application/json',
        ];
    }


    public function testValidEventDispatchesGenericAndTypedEvents(): void
    {
        Event::fake();
        $body = self::body('session.started');
        $this->call('POST', '/radius/webhook', [], [], [], self::signed($body), $body)->assertStatus(204);
        Event::assertDispatched(WebhookReceived::class, function (WebhookReceived $e): bool {
            return $e->type() === 'session.started' && $e->event->id === 'evt_1';
        });
        Event::assertDispatched(SessionStarted::class, function (SessionStarted $e): bool {
            return $e->externalId() === 'CUST-1042' && $e->data()['session_id'] === 'ses_1';
        });
    }

    public function testTypeWithoutClassOnlyDispatchesGeneric(): void
    {
        Event::fake();
        $body = self::body('edge.version_outdated');
        $this->call('POST', '/radius/webhook', [], [], [], self::signed($body), $body)->assertStatus(204);
        Event::assertDispatched(WebhookReceived::class);
        Event::assertNotDispatched(SessionStarted::class);
    }

    public function testConfiguredOverride(): void
    {
        $this->app['config']->set('nineradius.webhook.events', ['quota.80_percent' => SessionStarted::class]);
        Event::fake();
        $body = self::body('quota.80_percent');
        $this->call('POST', '/radius/webhook', [], [], [], self::signed($body), $body)->assertStatus(204);
        Event::assertDispatched(SessionStarted::class);
        Event::assertNotDispatched(QuotaWarning::class);
    }

    public function testBadSignatureIs401(): void
    {
        Event::fake();
        $body = self::body('session.started');
        $this->call('POST', '/radius/webhook', [], [], [], self::signed($body, 'msg_1', 'wrong-key-0123456789'), $body)->assertStatus(401);
        $this->call('POST', '/radius/webhook', [], [], [], ['CONTENT_TYPE' => 'application/json'], $body)->assertStatus(401);
        Event::assertNotDispatched(WebhookReceived::class);
    }

    public function testDuplicateIsDroppedAndListenerFailureAsksForRetry(): void
    {
        $calls = 0;
        $fail = true;
        Event::listen(SessionStarted::class, function () use (&$calls, &$fail): void {
            $calls++;
            if ($fail) {
                throw new \RuntimeException('listener down');
            }
        });
        $body = self::body('session.started', 'evt_dup');
        $this->call('POST', '/radius/webhook', [], [], [], self::signed($body), $body)->assertStatus(500);
        $fail = false;
        $this->call('POST', '/radius/webhook', [], [], [], self::signed($body), $body)->assertStatus(204);
        $this->call('POST', '/radius/webhook', [], [], [], self::signed($body), $body)->assertStatus(204);
        $this->assertSame(2, $calls, 'failed delivery retried once, duplicate after success dropped');
    }

    public function testRouteIsRegisteredWithName(): void
    {
        $this->assertNotNull(app('router')->getRoutes()->getByName('nineradius.webhook'));
    }
}
