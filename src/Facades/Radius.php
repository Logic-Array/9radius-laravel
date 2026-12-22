<?php

declare(strict_types=1);

namespace NineRadius\Laravel\Facades;

use Illuminate\Support\Facades\Facade;
use NineRadius\RadiusClient;

/**
 * @method static \NineRadius\Resource\SubscribersApi subscribers()
 * @method static \NineRadius\Resource\SessionsApi sessions()
 * @method static \NineRadius\Resource\ProfilesApi profiles()
 * @method static \NineRadius\Resource\NasApi nas()
 * @method static \NineRadius\Resource\IpPoolsApi ipPools()
 * @method static \NineRadius\Resource\ServiceClassesApi serviceClasses()
 * @method static \NineRadius\Resource\TenantsApi tenants()
 * @method static \NineRadius\Resource\UsageApi usage()
 * @method static \NineRadius\Resource\WebhooksApi webhooks()
 * @method static \NineRadius\Resource\LicenceApi licence()
 * @method static \NineRadius\Resource\EventsApi events()
 * @method static \NineRadius\Resource\VouchersApi vouchers()
 * @method static \NineRadius\Resource\LogExportsApi logExports()
 * @method static \NineRadius\Resource\RegulatorReportsApi regulatorReports()
 * @method static \NineRadius\Http\ApiResponse request(string $method, string $path, array<string, scalar|null> $query = [], array<array-key, mixed>|string|null $body = null, ?\NineRadius\Http\RequestOptions $options = null, ?string $contentType = null)
 *
 * @see RadiusClient
 */
final class Radius extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return RadiusClient::class;
    }
}
