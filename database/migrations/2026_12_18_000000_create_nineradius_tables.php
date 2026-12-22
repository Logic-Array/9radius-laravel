<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use NineRadius\Outbox\PdoOutboxStore;
use NineRadius\Webhook\PdoDeduper;

/*
 * The outbox (the same table and DDL as the 9radius Go and PHP SDKs, so
 * workers in either language can share it) and the webhook dedupe table.
 * A named class (not `return new class`) so that Laravel 7 can run it.
 * CREATE TABLE IF NOT EXISTS: safe when a connector already created them.
 */
class CreateNineradiusTables extends Migration
{
    public function __construct()
    {
        // Set the property instead of overriding getConnection(): its signature differs across Laravel versions.
        $c = config('nineradius.outbox.connection');
        $this->connection = is_string($c) && $c !== '' ? $c : null;
    }

    public function up()
    {
        $pdo = DB::connection($this->connection)->getPdo();
        (new PdoOutboxStore($pdo, $this->table('outbox.table', 'radius_outbox')))->migrate();
        (new PdoDeduper($pdo, $this->table('webhook.dedupe_table', 'radius_webhook_events')))->migrate();
    }

    public function down()
    {
        $schema = Schema::connection($this->connection);
        $schema->dropIfExists($this->table('webhook.dedupe_table', 'radius_webhook_events'));
        $schema->dropIfExists($this->table('outbox.table', 'radius_outbox'));
    }

    private function table(string $key, string $default): string
    {
        $t = config('nineradius.' . $key);

        return is_string($t) && $t !== '' ? $t : $default;
    }
}
