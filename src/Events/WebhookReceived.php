<?php

declare(strict_types=1);

namespace NineRadius\Laravel\Events;

/** Dispatched for every verified, not yet seen webhook event, whatever its type. */
final class WebhookReceived extends RadiusEvent
{
}
