<?php

declare(strict_types=1);

namespace NineRadius\Laravel\Console;

use Illuminate\Console\Command;
use NineRadius\Outbox\OutboxEntry;
use NineRadius\Outbox\OutboxException;
use NineRadius\Outbox\OutboxStore;

/** Puts dead entries back in the queue (attempts reset, same Idempotency-Key). */
final class OutboxReplayCommand extends Command
{
    /** @var string */
    protected $signature = 'radius:outbox:replay
        {id?* : Entry ids to replay}
        {--all : Replay every dead entry}';

    /** @var string */
    protected $description = 'Replay dead-lettered 9radius outbox entries';

    public function handle(OutboxStore $store): int
    {
        $ids = [];
        $arg = $this->argument('id');
        foreach (is_array($arg) ? $arg : [] as $id) {
            if (is_numeric($id)) {
                $ids[] = (int) $id;
            }
        }
        if ($this->option('all')) {
            $after = 0;
            do {
                $batch = $store->list(OutboxEntry::DEAD, $after, 500);
                foreach ($batch as $e) {
                    $ids[] = $e->id;
                    $after = $e->id;
                }
            } while (count($batch) === 500);
        }
        if ($ids === []) {
            $this->error('give entry ids or --all');

            return 1;
        }
        $now = (int) floor(microtime(true) * 1000);
        $ok = 0;
        $failed = 0;
        foreach (array_unique($ids) as $id) {
            try {
                $store->replay($id, $now);
                $ok++;
            } catch (OutboxException $e) {
                $this->warn(sprintf('#%d: %s', $id, $e->getMessage()));
                $failed++;
            }
        }
        $this->info(sprintf('replayed %d entries', $ok));

        return $failed > 0 ? 1 : 0;
    }
}
