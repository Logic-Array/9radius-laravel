<?php

declare(strict_types=1);

namespace NineRadius\Laravel\Events;

/** `quota.80_percent`: 80% of the data or time quota used (once per period). */
final class QuotaWarning extends RadiusEvent
{
}
