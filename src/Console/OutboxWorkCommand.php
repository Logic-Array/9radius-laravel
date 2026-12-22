<?php

declare(strict_types=1);

namespace NineRadius\Laravel\Console;

use Illuminate\Console\Command;
use NineRadius\Laravel\Config;
use NineRadius\Laravel\Outbox;
use NineRadius\Outbox\OutboxEntry;

/**
 * Delivers the outbox. From the scheduler (--once: drain what is due, then
 * exit) or as a supervisor process (stops on SIGTERM/SIGINT or after
 * --max-seconds). Several workers may run: claims are compare-and-set.
 */
final class OutboxWorkCommand extends Command
{
    /** @var string */
    protected $signature = 'radius:outbox:work
        {--once : Drain the entries due now, then exit (for the scheduler)}
        {--max-seconds= : Stop after this many seconds}
        {--batch= : Entries per batch}';

    /** @var string */
    protected $description = 'Send queued 9radius API calls (retries with backoff, dead-letters after the limit)';

    private bool $stop = false;

    public function handle(): int
    {
        $config = Config::of($this->laravel);
        $overrides = [];
        $batchOpt = $this->option('batch');
        if (is_numeric($batchOpt)) {
            $overrides['batchSize'] = max(1, (int) $batchOpt);
        }
        $batch = (int) ($overrides['batchSize'] ?? $config->int('outbox.batch_size', 50));
        $poll = $config->float('outbox.poll_interval', 1.0);
        $maxOpt = $this->option('max-seconds');
        $until = is_numeric($maxOpt) ? microtime(true) + (float) $maxOpt : null;
        $once = (bool) $this->option('once');

        if (!$once && function_exists('pcntl_async_signals')) {
            pcntl_async_signals(true);
            pcntl_signal(SIGTERM, function (): void {
                $this->stop = true;
            });
            pcntl_signal(SIGINT, function (): void {
                $this->stop = true;
            });
        }

        $outbox = $this->outbox();
        $worker = $outbox->worker($overrides);
        $sent = 0;
        while (!$this->stop && ($until === null || microtime(true) < $until)) {
            try {
                $n = $worker->runOnce();
            } catch (\Throwable $e) {
                // Lost DB connection or similar: reconnect, rebuild, back off.
                $this->error('9radius: outbox worker error: ' . $e->getMessage());
                if ($once) {
                    return 1;
                }
                $this->laravel->make('db')->reconnect($config->nullableString('outbox.connection'));
                $outbox = $this->outbox();
                $worker = $outbox->worker($overrides);
                usleep((int) (max($poll, 1.0) * 1000000));
                continue;
            }
            $sent += $n;
            if ($once && $n === 0) {
                break;
            }
            if ($n < $batch && !$once) {
                usleep((int) ($poll * 1000000));
            }
        }
        $store = $outbox->store();
        $this->info(sprintf('processed %d entries; pending %d, dead %d', $sent, $store->count(OutboxEntry::PENDING), $store->count(OutboxEntry::DEAD)));

        return 0;
    }

    private function outbox(): Outbox
    {
        return $this->laravel->make(Outbox::class);
    }
}
