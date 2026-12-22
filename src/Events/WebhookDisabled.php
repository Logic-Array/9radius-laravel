<?php

declare(strict_types=1);

namespace NineRadius\Laravel\Events;

/** `webhook.disabled`: The server disabled a webhook endpoint after repeated failures. */
final class WebhookDisabled extends RadiusEvent
{
}
