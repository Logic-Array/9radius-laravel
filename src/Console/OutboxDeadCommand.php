<?php

declare(strict_types=1);

namespace NineRadius\Laravel\Console;

use Illuminate\Console\Command;
use NineRadius\Outbox\OutboxEntry;
use NineRadius\Outbox\OutboxStore;

/** Lists dead-lettered outbox entries (they need a human: fix the cause, then replay). */
final class OutboxDeadCommand extends Command
{
    /** @var string */
    protected $signature = 'radius:outbox:dead
        {--after=0 : Show entries with an id above this}
        {--limit=50 : How many}
        {--json : Print JSON lines instead of a table}';

    /** @var string */
    protected $description = 'List dead-lettered 9radius outbox entries';

    public function handle(OutboxStore $store): int
    {
        $after = is_numeric($this->option('after')) ? (int) $this->option('after') : 0;
        $limit = is_numeric($this->option('limit')) ? max(1, (int) $this->option('limit')) : 50;
        $rows = [];
        foreach ($store->list(OutboxEntry::DEAD, $after, $limit) as $e) {
            $rows[] = [
                'id' => $e->id, 'label' => $e->label, 'method' => $e->method, 'path' => $e->path,
                'attempts' => $e->attempts, 'http' => $e->lastHttpStatus, 'request_id' => $e->lastRequestId,
                'error' => mb_strimwidth($e->lastError, 0, 120, '…'),
                'updated' => gmdate('Y-m-d H:i:s', intdiv($e->updatedAt, 1000)) . 'Z',
            ];
        }
        if ($this->option('json')) {
            foreach ($rows as $r) {
                $this->line((string) json_encode($r, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
            }
        } elseif ($rows === []) {
            $this->info('no dead entries');
        } else {
            $this->table(array_keys($rows[0]), $rows);
        }
        $this->line(sprintf('dead total: %d', $store->count(OutboxEntry::DEAD)));

        return 0;
    }
}
