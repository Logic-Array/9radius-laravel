<?php

declare(strict_types=1);

namespace NineRadius\Laravel\Console;

use Illuminate\Console\Command;
use NineRadius\Laravel\Config;
use NineRadius\Outbox\PdoOutboxStore;

/** Deletes delivered (done) entries older than N days. Dead entries are never purged. */
final class OutboxPurgeCommand extends Command
{
    /** @var string */
    protected $signature = 'radius:outbox:purge {--days= : Keep done entries this many days (default: config outbox.purge_after_days)}';

    /** @var string */
    protected $description = 'Delete delivered 9radius outbox entries older than N days';

    public function handle(PdoOutboxStore $store): int
    {
        $days = $this->option('days');
        $keep = is_numeric($days) ? max(0, (int) $days) : Config::of($this->laravel)->int('outbox.purge_after_days', 7);
        $cutoff = (int) floor(microtime(true) * 1000) - $keep * 86400 * 1000;
        $n = $store->purgeDone($cutoff);
        $this->info(sprintf('purged %d done entries older than %d days', $n, $keep));

        return 0;
    }
}
