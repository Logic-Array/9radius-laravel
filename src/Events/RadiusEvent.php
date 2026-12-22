<?php

declare(strict_types=1);

namespace NineRadius\Laravel\Events;

use NineRadius\Webhook\CloudEvent;

/**
 * Base of the typed webhook events. Plain serialisable data, so listeners
 * may implement ShouldQueue. A listener that throws (synchronously) makes
 * the webhook answer 500 and 9radius retries the delivery.
 */
abstract class RadiusEvent
{
    /** The verified CloudEvents envelope. */
    public CloudEvent $event;

    final public function __construct(CloudEvent $event)
    {
        $this->event = $event;
    }

    public function type(): string
    {
        return $this->event->type;
    }

    /** @return array<string, mixed> */
    public function data(): array
    {
        return $this->event->data;
    }

    /** @return array{id: ?string, username: ?string, external_id: ?string}|null */
    public function subscriber(): ?array
    {
        return $this->event->subscriber();
    }

    /** The subscriber's ERP id (external_id), when the event carries one. */
    public function externalId(): ?string
    {
        $s = $this->subscriber();

        return $s !== null ? $s['external_id'] : null;
    }
}
