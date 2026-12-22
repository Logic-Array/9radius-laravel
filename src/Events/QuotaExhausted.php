<?php

declare(strict_types=1);

namespace NineRadius\Laravel\Events;

/** `quota.100_percent`: The quota is used up; action tells fup, reject or redirect. */
final class QuotaExhausted extends RadiusEvent
{
}
