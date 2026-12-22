<?php

declare(strict_types=1);

namespace NineRadius\Laravel\Tests;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use NineRadius\Laravel\Jobs\DrainOutbox;
use NineRadius\Laravel\Outbox;
use NineRadius\Outbox\OutboxEntry;
use NineRadius\Outbox\OutboxStore;

final class OutboxCommandsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('migrate:fresh')->assertExitCode(0);
    }

    private function outbox(): Outbox
    {
        return $this->app->make(Outbox::class);
    }

    private function store(): OutboxStore
    {
        return $this->app->make(OutboxStore::class);
    }

    public function testMigrationCreatesSharedTables(): void
    {
        $this->assertTrue(Schema::hasTable('radius_outbox'));
        $this->assertTrue(Schema::hasTable('radius_webhook_events'));
        foreach (['idempotency_key', 'ordering_key', 'next_attempt_at', 'last_request_id'] as $col) {
            $this->assertTrue(Schema::hasColumn('radius_outbox', $col), $col);
        }
        $this->artisan('migrate:rollback')->assertExitCode(0);
        $this->assertFalse(Schema::hasTable('radius_outbox'));
    }

    public function testEnqueueInTransactionAndWorkOnce(): void
    {
        $http = $this->fakeHttp(new FakeHttp(FakeHttp::json(200, ['id' => 'sub_1', 'username' => 'u', 'status' => 'active', 'profile_id' => 'p'])));
        DB::transaction(function (): void {
            $this->outbox()->send('POST', 'subscribers/ext:C1/actions/activate', ['reason' => 'paid'], 'pay-881', 'sub:C1', 'activate C1');
            $this->outbox()->send('POST', 'subscribers/ext:C1/actions/activate', ['reason' => 'paid'], 'pay-881'); // same key: stored once
        });
        $this->assertSame(1, $this->store()->count(OutboxEntry::PENDING));

        $this->artisan('radius:outbox:work', ['--once' => true])
            ->expectsOutput('processed 1 entries; pending 0, dead 0')
            ->assertExitCode(0);
        $this->assertCount(1, $http->requests);
        $this->assertSame('pay-881', $http->requests[0]->getHeaderLine('Idempotency-Key'));
        $this->assertSame(1, $this->store()->count(OutboxEntry::DONE));
    }

    public function testRolledBackTransactionQueuesNothing(): void
    {
        try {
            DB::transaction(function (): void {
                $this->outbox()->send('POST', 'subscribers', ['username' => 'u']);
                throw new \RuntimeException('erp failed');
            });
        } catch (\RuntimeException $e) {
            $this->assertSame('erp failed', $e->getMessage());
        }
        $this->assertSame(0, $this->store()->count(OutboxEntry::PENDING));
    }

    public function testDeadListReplayAndPurge(): void
    {
        $this->fakeHttp(new FakeHttp(FakeHttp::problem(422, 'validation_failed')));
        $e = $this->outbox()->send('POST', 'subscribers', ['username' => ''], 'bad-1', '', 'create bad');
        $this->artisan('radius:outbox:work', ['--once' => true])->assertExitCode(0);
        $this->assertSame(1, $this->store()->count(OutboxEntry::DEAD));

        $this->artisan('radius:outbox:dead')
            ->expectsOutput('dead total: 1')
            ->assertExitCode(0);
        $this->artisan('radius:outbox:dead', ['--json' => true])->assertExitCode(0);

        $this->artisan('radius:outbox:replay')->assertExitCode(1);
        $this->artisan('radius:outbox:replay', ['id' => [(string) $e->id]])
            ->expectsOutput('replayed 1 entries')
            ->assertExitCode(0);
        $this->assertSame(1, $this->store()->count(OutboxEntry::PENDING));
        $this->artisan('radius:outbox:replay', ['--all' => true])->assertExitCode(1); // nothing dead now

        $this->fakeHttp(new FakeHttp(FakeHttp::json(201, ['id' => 'sub_1'])));
        $this->artisan('radius:outbox:work', ['--once' => true])->assertExitCode(0);
        $this->assertSame(1, $this->store()->count(OutboxEntry::DONE));
        usleep(5000); // purge deletes entries strictly older than the cutoff
        $this->artisan('radius:outbox:purge', ['--days' => 0])
            ->expectsOutput('purged 1 done entries older than 0 days')
            ->assertExitCode(0);
        $this->assertSame(0, $this->store()->count(OutboxEntry::DONE));
    }

    public function testDrainOutboxJob(): void
    {
        $http = $this->fakeHttp(new FakeHttp(FakeHttp::json(200, ['id' => 'x'])));
        $this->outbox()->send('DELETE', 'subscribers/ext:C9');
        dispatch(new DrainOutbox());
        $this->assertCount(1, $http->requests);
        $this->assertSame(0, $this->store()->count(OutboxEntry::PENDING));
    }
}
