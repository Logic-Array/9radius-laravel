<?php

declare(strict_types=1);

namespace NineRadius\Laravel\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Queue\InteractsWithQueue;
use NineRadius\Laravel\Outbox;

/**
 * Queue job that delivers what is due in the outbox (one batch, or up to
 * $maxBatches). Dispatch it after enqueueing for near-instant delivery;
 * keep radius:outbox:work --once in the scheduler as the safety net.
 */
final class DrainOutbox implements ShouldQueue
{
    use InteractsWithQueue;
    use Queueable;

    /** @var int */
    public $tries = 1;

    private int $maxBatches;

    public function __construct(int $maxBatches = 10)
    {
        $this->maxBatches = max(1, $maxBatches);
    }

    public function handle(Outbox $outbox): void
    {
        $worker = $outbox->worker();
        for ($i = 0; $i < $this->maxBatches; $i++) {
            if ($worker->runOnce() === 0) {
                return;
            }
        }
    }
}
