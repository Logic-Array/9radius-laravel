<?php

declare(strict_types=1);

namespace NineRadius\Laravel\Events;

/** `coa.failed`: NAK, timeout or driver failure; error_cause tells why. */
final class CoaFailed extends RadiusEvent
{
}
