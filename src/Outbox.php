<?php

declare(strict_types=1);

namespace NineRadius\Laravel;

use Psr\Log\LoggerInterface;
use NineRadius\Outbox\Executor;
use NineRadius\Outbox\OutboxEntry;
use NineRadius\Outbox\OutboxStore;
use NineRadius\Outbox\OutboxWorker;

/**
 * The durable outbox on the configured connection. Enqueue inside your own
 * DB transaction (same connection) so the change and the API call commit
 * together; a worker delivers it with retries, then dead-letters.
 *
 *     DB::transaction(function () use ($outbox) {
 *         // … your change …
 *         $outbox->send('POST', 'subscribers/ext:C1/actions/activate', ['reason' => 'paid'], 'pay-881');
 *     });
 */
final class Outbox
{
    private OutboxStore $store;
    private Config $config;
    private LoggerInterface $logger;
    /** @var \Closure(): Executor */
    private \Closure $executor;

    /** @param callable(): Executor $executor */
    public function __construct(OutboxStore $store, Config $config, LoggerInterface $logger, callable $executor)
    {
        $this->store = $store;
        $this->config = $config;
        $this->logger = $logger;
        $this->executor = \Closure::fromCallable($executor);
    }

    public function store(): OutboxStore
    {
        return $this->store;
    }

    /**
     * Queues one API call. The same $idempotencyKey enqueued twice is stored
     * once; derive it from your operation (e.g. "pay-881").
     *
     * @param array<array-key, mixed>|string|null $body
     */
    public function send(string $method, string $path, $body = null, ?string $idempotencyKey = null, string $orderingKey = '', string $label = ''): OutboxEntry
    {
        $e = OutboxEntry::create($method, $path, $body, $idempotencyKey);
        if ($orderingKey !== '') {
            $e = $e->withOrderingKey($orderingKey);
        }
        if ($label !== '') {
            $e = $e->withLabel($label);
        }
        $this->store->enqueue($e);

        return $e;
    }

    public function enqueue(OutboxEntry $entry): void
    {
        $this->store->enqueue($entry);
    }

    /**
     * A worker configured from config('nineradius.outbox').
     *
     * @param array<string, mixed> $options overrides, OutboxWorker::create() keys
     */
    public function worker(array $options = []): OutboxWorker
    {
        $c = $this->config;

        return OutboxWorker::create($this->store, ($this->executor)(), $options + [
            'logger' => $this->logger,
            'maxAttempts' => $c->int('outbox.max_attempts', 25),
            'maxAgeSeconds' => $c->int('outbox.max_age_seconds', 86400),
            'baseDelaySeconds' => $c->float('outbox.base_delay', 1.0),
            'maxDelaySeconds' => $c->float('outbox.max_delay', 3600.0),
            'batchSize' => $c->int('outbox.batch_size', 50),
            'leaseSeconds' => $c->int('outbox.lease_seconds', 120),
            'pollIntervalSeconds' => $c->float('outbox.poll_interval', 1.0),
            'onDead' => function (OutboxEntry $e, \Throwable $err): void {
                $this->logger->error('9radius: outbox entry dead-lettered', [
                    'id' => $e->id, 'label' => $e->label, 'path' => $e->path, 'error' => $err->getMessage(),
                ]);
            },
        ]);
    }
}
