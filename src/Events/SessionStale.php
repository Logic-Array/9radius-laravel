<?php

declare(strict_types=1);

namespace NineRadius\Laravel\Events;

/** `session.stale`: A session closed by stale cleanup. */
final class SessionStale extends RadiusEvent
{
}
