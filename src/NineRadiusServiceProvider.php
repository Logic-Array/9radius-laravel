<?php

declare(strict_types=1);

namespace NineRadius\Laravel;

use GuzzleHttp\Client as Guzzle;
use GuzzleHttp\Psr7\HttpFactory;
use Illuminate\Contracts\Container\Container;
use Illuminate\Support\ServiceProvider;
use Psr\Http\Client\ClientInterface;
use Psr\Log\LoggerInterface;
use NineRadius\Http\RetryPolicy;
use NineRadius\Laravel\Console\OutboxDeadCommand;
use NineRadius\Laravel\Console\OutboxPurgeCommand;
use NineRadius\Laravel\Console\OutboxReplayCommand;
use NineRadius\Laravel\Console\OutboxWorkCommand;
use NineRadius\Outbox\ClientExecutor;
use NineRadius\Outbox\OutboxStore;
use NineRadius\Outbox\PdoOutboxStore;
use NineRadius\RadiusClient;
use NineRadius\Webhook\PdoDeduper;
use NineRadius\Webhook\WebhookReceiver;
use NineRadius\Webhook\WebhookVerifier;

/**
 * Registers the 9radius client (container + facade), the outbox, the
 * webhook route and the artisan commands. Auto-discovered.
 */
final class NineRadiusServiceProvider extends ServiceProvider
{
    public const CONFIG = 'nineradius';

    /** Container key of the PSR-18 client; bind your own (proxy, tests) to replace Guzzle. */
    public const HTTP_CLIENT = 'nineradius.http';

    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__ . '/../config/nineradius.php', self::CONFIG);

        $this->app->singleton(self::HTTP_CLIENT, static function (Container $app): ClientInterface {
            $c = Config::of($app);

            return new Guzzle([
                'timeout' => $c->float('timeout', 10.0),
                'connect_timeout' => $c->float('connect_timeout', 3.0),
                'http_errors' => false,
            ]);
        });

        $this->app->singleton(RadiusClient::class, static function (Container $app): RadiusClient {
            $c = Config::of($app);
            $key = $c->string('api_key');
            if ($key === '') {
                throw new \RuntimeException('9radius: set NINERADIUS_API_KEY (config nineradius.api_key)');
            }
            $f = new HttpFactory();
            $http = $app->make(self::HTTP_CLIENT);
            if (!$http instanceof ClientInterface) {
                throw new \RuntimeException('9radius: ' . self::HTTP_CLIENT . ' must be a PSR-18 client');
            }

            return RadiusClient::create($c->string('base_url'), $key, $http, $f, $f, [
                'retryPolicy' => new RetryPolicy(
                    max(1, $c->int('retry.max_attempts', 5)),
                    $c->float('retry.base_delay', 0.5),
                    $c->float('retry.max_delay', 30.0),
                    $c->float('retry.max_elapsed', 120.0)
                ),
                'logger' => self::logger($app),
                'tenantId' => $c->string('tenant_id') !== '' ? $c->string('tenant_id') : null,
                'userAgent' => $c->string('user_agent') !== '' ? $c->string('user_agent') : null,
            ]);
        });
        $this->app->alias(RadiusClient::class, 'nineradius');

        // Not singletons: each resolve takes the connection's current PDO (long-running workers reconnect).
        $this->app->bind(OutboxStore::class, static function (Container $app): OutboxStore {
            $c = Config::of($app);

            return new PdoOutboxStore(Config::pdo($app, $c->nullableString('outbox.connection')), $c->string('outbox.table', 'radius_outbox'));
        });
        $this->app->bind(PdoOutboxStore::class, static function (Container $app): PdoOutboxStore {
            $s = $app->make(OutboxStore::class);
            if (!$s instanceof PdoOutboxStore) {
                throw new \RuntimeException('9radius: OutboxStore is not a PdoOutboxStore');
            }

            return $s;
        });
        $this->app->bind(Outbox::class, static function (Container $app): Outbox {
            return new Outbox($app->make(OutboxStore::class), Config::of($app), self::logger($app), static function () use ($app): ClientExecutor {
                return new ClientExecutor($app->make(RadiusClient::class));
            });
        });

        $this->app->bind(WebhookReceiver::class, static function (Container $app): WebhookReceiver {
            $c = Config::of($app);
            $secrets = $c->stringList('webhook.secrets');
            if ($secrets === []) {
                throw new \RuntimeException('9radius: set NINERADIUS_WEBHOOK_SECRET (config nineradius.webhook.secrets)');
            }
            $dedupe = new PdoDeduper(Config::pdo($app, $c->nullableString('outbox.connection')), $c->string('webhook.dedupe_table', 'radius_webhook_events'));

            return new WebhookReceiver(new WebhookVerifier($secrets, $c->int('webhook.tolerance_seconds', 300)), $dedupe, self::logger($app));
        });
    }

    public function boot(): void
    {
        $this->publishes([__DIR__ . '/../config/nineradius.php' => $this->app->configPath('nineradius.php')], 'nineradius-config');
        $this->publishes([__DIR__ . '/../database/migrations' => $this->app->databasePath('migrations')], 'nineradius-migrations');
        $this->loadMigrationsFrom(__DIR__ . '/../database/migrations');

        if ($this->app->runningInConsole()) {
            $this->commands([
                OutboxWorkCommand::class,
                OutboxDeadCommand::class,
                OutboxReplayCommand::class,
                OutboxPurgeCommand::class,
            ]);
        }

        if (Config::of($this->app)->bool('webhook.enabled', true)) {
            $this->loadRoutesFrom(__DIR__ . '/../routes/webhook.php');
        }
    }

    public static function logger(Container $app): LoggerInterface
    {
        $ch = Config::of($app)->string('log_channel');
        $log = $app->make('log');
        $logger = $ch !== '' && method_exists($log, 'channel') ? $log->channel($ch) : $log;

        return $logger instanceof LoggerInterface ? $logger : $app->make(LoggerInterface::class);
    }
}
