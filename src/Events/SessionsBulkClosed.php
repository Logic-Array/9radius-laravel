<?php

declare(strict_types=1);

namespace NineRadius\Laravel\Events;

/** `session.bulk_closed`: A NAS rebooted (Accounting-On/Off); closed_count sessions were closed. */
final class SessionsBulkClosed extends RadiusEvent
{
}
