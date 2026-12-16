<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Infrastructure\Geo\GeoContext;
use App\Infrastructure\Geo\Resolvers\HeaderGeoResolver;
use App\Infrastructure\Geo\Resolvers\IpGeoResolver;
use App\Infrastructure\Geo\Resolvers\ProfileGeoResolver;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

final class GeoResolversTest extends TestCase
{
    public function test_header_resolver_builds_a_context(): void
    {
        $request = Request::create('/', 'GET', server: ['HTTP_X_COUNTRY' => 'SA', 'HTTP_X_CITY' => 'Riyadh']);

        $context = (new HeaderGeoResolver)->resolve($request);

        $this->assertInstanceOf(GeoContext::class, $context);
        $this->assertSame('SA', $context->country);
        $this->assertSame('SAR', $context->currency);
        $this->assertSame('header', $context->source);
    }

    public function test_header_resolver_passes_without_a_country_header(): void
    {
        $this->assertNull((new HeaderGeoResolver)->resolve(Request::create('/')));
    }

    public function test_profile_resolver_builds_a_context_from_the_user(): void
    {
        $request = Request::create('/');
        $request->setUserResolver(fn () => (object) ['country_code' => 'AE', 'city' => 'Dubai']);

        $context = (new ProfileGeoResolver)->resolve($request);

        $this->assertInstanceOf(GeoContext::class, $context);
        $this->assertSame('AED', $context->currency);
        $this->assertSame('profile', $context->source);
    }

    public function test_ip_resolver_builds_a_context_from_a_lookup(): void
    {
        Cache::put('geoip:203.0.113.9', (object) [
            'countryCode' => 'SA', 'cityName' => 'Jeddah', 'timezone' => 'Asia/Riyadh',
            'latitude' => '21.5', 'longitude' => '39.2',
        ], 60);
        $request = Request::create('/', server: ['REMOTE_ADDR' => '203.0.113.9']);

        $context = (new IpGeoResolver)->resolve($request);

        $this->assertInstanceOf(GeoContext::class, $context);
        $this->assertSame('SA', $context->country);
        $this->assertSame(21.5, $context->latitude);
        $this->assertSame('ip', $context->source);
    }

    public function test_warm_up_keeps_the_resolved_context_as_the_request_singleton(): void
    {
        GeoContext::clear();
        GeoContext::warmUp(Request::create('/', 'GET', server: ['HTTP_X_COUNTRY' => 'KW']));

        $this->assertSame('header', GeoContext::current()->source);
        $this->assertSame('KWD', GeoContext::current()->currency);

        GeoContext::clear();
    }
}
