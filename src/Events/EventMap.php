<?php

declare(strict_types=1);

namespace NineRadius\Laravel\Events;

/** CloudEvents type → typed Laravel event (see the 9radius event catalog). */
final class EventMap
{
    /** @var array<string, class-string<RadiusEvent>> */
    public const DEFAULT = [
        'auth.accepted' => AuthAccepted::class,
        'auth.rejected' => AuthRejected::class,
        'session.started' => SessionStarted::class,
        'session.updated' => SessionUpdated::class,
        'session.stopped' => SessionStopped::class,
        'session.stale' => SessionStale::class,
        'session.bulk_closed' => SessionsBulkClosed::class,
        'quota.80_percent' => QuotaWarning::class,
        'quota.100_percent' => QuotaExhausted::class,
        'quota.reset' => QuotaReset::class,
        'boost.started' => BoostStarted::class,
        'boost.ended' => BoostEnded::class,
        'subscriber.created' => SubscriberCreated::class,
        'subscriber.updated' => SubscriberUpdated::class,
        'subscriber.deleted' => SubscriberDeleted::class,
        'subscriber.activated' => SubscriberActivated::class,
        'subscriber.suspended' => SubscriberSuspended::class,
        'subscriber.expired' => SubscriberExpired::class,
        'subscriber.disabled' => SubscriberDisabled::class,
        'subscriber.mac_learned' => SubscriberMacLearned::class,
        'coa.acked' => CoaAcked::class,
        'coa.failed' => CoaFailed::class,
        'nas.up' => NasUp::class,
        'nas.down' => NasDown::class,
        'nas.accounting_silent' => NasAccountingSilent::class,
        'nas.unknown_client' => NasUnknownClient::class,
        'nas.created' => NasCreated::class,
        'nas.updated' => NasUpdated::class,
        'nas.deleted' => NasDeleted::class,
        'profile.created' => ProfileCreated::class,
        'profile.updated' => ProfileUpdated::class,
        'profile.deleted' => ProfileDeleted::class,
        'webhook.disabled' => WebhookDisabled::class,
    ];

    /**
     * The default map with the configured overrides (config nineradius.webhook.events).
     *
     * @param array<array-key, mixed> $overrides
     *
     * @return array<string, class-string<RadiusEvent>>
     */
    public static function with(array $overrides): array
    {
        $map = self::DEFAULT;
        foreach ($overrides as $type => $class) {
            if (!is_string($type) || !is_string($class) || !is_subclass_of($class, RadiusEvent::class)) {
                throw new \InvalidArgumentException(sprintf('9radius: webhook.events[%s] must be a subclass of %s', (string) $type, RadiusEvent::class));
            }
            $map[$type] = $class;
        }

        return $map;
    }
}
