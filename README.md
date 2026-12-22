# 9radius for Laravel (`logicarray/9radius-laravel`)

Laravel integration of the [9radius PHP SDK](../php/README.md): the API client in the container
and as a facade, the durable outbox with artisan commands, and a webhook route that verifies
signatures and fires Laravel events.

## Supported versions

One release line covers every version below; Composer picks the matching Illuminate packages.

| Laravel | PHP | Status |
|---|---|---|
| 13 | 8.3 – 8.4 | supported (tested locally on PHP 8.4: 13.48 and lowest 13.0.0) |
| 12 | 8.2 – 8.4 | supported (tested locally on PHP 8.4: 12.77 and lowest 12.0.1) |
| 11 | 8.2 – 8.4 | supported (tested locally on PHP 8.4: 11.57 and lowest 11.0.3) |
| 10 | 8.1 – 8.3 | supported (tested locally on PHP 8.4: 10.50 and lowest 10.0.0) |
| 9 | 8.0 – 8.2 | supported (tested locally on PHP 8.4: 9.52 and lowest 9.0.0) |
| 8 | 7.4 – 8.1 | supported (tested locally on PHP 8.4: 8.83; the lowest set, 8.12, resolves but only runs on its own PHP versions, CI) |
| 7 | 7.4 – 8.0 | supported (resolves to 7.30 / lowest 7.29; Laravel 7 itself does not run on PHP 8.4, so it is tested on PHP 7.4 in CI only) |

The outbox and webhook tests also pass with the test database on MySQL 8 and PostgreSQL 16
(`RS_LARAVEL_TEST_DB_URL`, see Tests).

The GitHub Actions workflow (`.github/workflows/laravel.yml` in the repo root) pins each Laravel
major with its Testbench and runs Laravel 7/PHP 7.4 (lowest and highest), 8/PHP 7.4 and 8.0,
9/PHP 8.0 and 8.2, 10/PHP 8.1 and 8.3, 11/PHP 8.2 and 8.4, 12/PHP 8.2 and 8.4, 13/PHP 8.3 and 8.4,
and 13/PHP 8.4 with the lowest dependencies.

**Laravel 7–10 and PHP 7.4/8.0 are end of life** and no longer get security fixes (Composer even
refuses to install those Laravel releases by default because of published advisories). They are
supported so that older ERPs can integrate, but **upgrading to Laravel 12+ on PHP 8.3+ is strongly
recommended**.

## Install

```
composer require logicarray/9radius-laravel
php artisan vendor:publish --tag=nineradius-config      # optional: config/nineradius.php
php artisan migrate                                          # radius_outbox + radius_webhook_events
```

The service provider and the `Radius` facade alias are auto-discovered. `.env`:

```
NINERADIUS_URL=https://radius.example.com/v1
NINERADIUS_API_KEY=rsk_live_…
NINERADIUS_WEBHOOK_SECRET=whsec_…          # comma-separated: old,new while rotating
# optional
NINERADIUS_TENANT_ID=                      # platform keys only
NINERADIUS_TIMEOUT=10
NINERADIUS_CONNECT_TIMEOUT=3
NINERADIUS_RETRY_ATTEMPTS=5
NINERADIUS_LOG_CHANNEL=
NINERADIUS_OUTBOX_CONNECTION=              # default: the default DB connection
NINERADIUS_WEBHOOK_PATH=radius/webhook
```

## The client

```php
use NineRadius\Laravel\Facades\Radius;
use NineRadius\RadiusClient;
use NineRadius\Http\RequestOptions;

$id = RadiusClient::extId($customer->code);               // "ext:CUST-1042"
Radius::subscribers()->suspend($id, 'unpaid invoice');
Radius::subscribers()->changeProfile($id, RadiusClient::extId('PKG-40M'));
$live = Radius::sessions()->list(['subscriber_id' => $id]);
$usage = Radius::usage()->top(now()->startOfMonth(), now(), 20);
Radius::subscribers()->bindLastSeenLine($id);                       // line lock
Radius::vouchers()->createBatch(['name' => 'Eid', 'quantity' => 100]);
Radius::regulatorReports()->list();
Radius::logExports()->list();

// or inject it
public function __construct(RadiusClient $radius) { … }
```

Every call retries temporary failures with backoff, sends an Idempotency-Key on mutations (reused
across retries) and logs retries to `NINERADIUS_LOG_CHANNEL`. To replace the HTTP client (proxy,
tests), bind a PSR-18 client to `NineRadiusServiceProvider::HTTP_CLIENT`.

## Outbox: nothing is lost

Write the API call to the outbox in the same DB transaction as your own change; the worker sends it
with retries (1 s … 1 h backoff), and after 25 attempts or 24 h it becomes a dead letter for a human.

```php
use NineRadius\Laravel\Outbox;

DB::transaction(function () use ($payment, $outbox) {
    $payment->save();
    $outbox->send(
        'POST', 'subscribers/ext:' . $payment->customer_code . '/actions/activate',
        ['reason' => 'payment ' . $payment->id],
        'pay-' . $payment->id,                    // Idempotency-Key: a repeat is a no-op
        'sub:' . $payment->customer_code,         // ordering key: one customer's calls in order
        'activate ' . $payment->customer_code     // label for the dead-letter list
    );
});
// optional, for near-instant delivery through your queue:
NineRadius\Laravel\Jobs\DrainOutbox::dispatch();
```

The outbox uses `outbox.connection` (default: the default connection); enqueue on that same
connection for the transaction to cover both writes. The table is the one the Go SDK uses too.

| Command | What |
|---|---|
| `radius:outbox:work` | Long-running worker (supervisor); stops on SIGTERM/SIGINT or `--max-seconds` |
| `radius:outbox:work --once` | Drain what is due and exit: schedule it every minute as a safety net |
| `radius:outbox:dead [--json]` | List dead letters (error, HTTP status, request id) |
| `radius:outbox:replay {id*} / --all` | Put dead letters back in the queue (same Idempotency-Key) |
| `radius:outbox:purge [--days=7]` | Delete delivered entries older than N days (dead ones stay) |

```php
// app/Console/Kernel.php (Laravel 7–10) or routes/console.php (11+)
$schedule->command('radius:outbox:work --once')->everyMinute()->withoutOverlapping();
$schedule->command('radius:outbox:purge')->daily();
```

## Webhooks → Laravel events

`POST /radius/webhook` (outside the `web` group, so no CSRF) verifies the Standard Webhooks signature
on the raw body, drops duplicates (`radius_webhook_events`), and dispatches:

- `NineRadius\Laravel\Events\WebhookReceived` for every event, and
- a typed event for known types: `SessionStarted`, `SessionUpdated`, `SessionStopped`, `SessionStale`,
  `SessionsBulkClosed`, `AuthAccepted`, `AuthRejected`, `QuotaWarning` (80%), `QuotaExhausted`,
  `QuotaReset`, `BoostStarted`, `BoostEnded`, `SubscriberCreated`/`Updated`/`Deleted`/`Activated`/
  `Suspended`/`Expired`/`Disabled`/`MacLearned`, `CoaAcked`, `CoaFailed`, `NasUp`, `NasDown`,
  `NasAccountingSilent`, `NasUnknownClient`, `NasCreated`/`Updated`/`Deleted`,
  `ProfileCreated`/`Updated`/`Deleted`, `WebhookDisabled`.

```php
use NineRadius\Laravel\Events\SessionStarted;

Event::listen(SessionStarted::class, function (SessionStarted $e) {
    $customer = Customer::where('code', $e->externalId())->first();
    $e->data()['framed_ipv4'] ?? null;
    $e->event->id;  // CloudEvents envelope: id, type, time, tenantId, data
});
```

A synchronous listener that throws makes the route answer 500 and 9radius retries the delivery (an
event id is marked seen only after every listener succeeded). Listeners may implement `ShouldQueue`:
the events hold only plain data. Map other types to your own classes (subclasses of `RadiusEvent`)
with `webhook.events` in the config. Create the endpoint once with
`Radius::webhooks()->create(['url' => route('nineradius.webhook'), 'event_types' => ['session.*', 'quota.*']])`
and store the returned `secret`.

## Tests

```
composer install
vendor/bin/phpunit                                                   # SQLite in memory
RS_LARAVEL_TEST_DB_URL="pgsql://user@127.0.0.1:5432/db" vendor/bin/phpunit   # also PostgreSQL
RS_LARAVEL_TEST_DB_URL="mysql://user:pass@127.0.0.1:3306/db" vendor/bin/phpunit   # also MySQL
vendor/bin/phpstan analyse                                           # level 6
```

Older Laravel versions locally: `COMPOSER_NO_SECURITY_BLOCKING=1 composer update -W --with "illuminate/support:^7.0" --with "orchestra/testbench:^5.0"`
(Testbench 5 = Laravel 7, 6 = 8, 7 = 9, 8 = 10, 9 = 11, 10 = 12, 11 = 13).
