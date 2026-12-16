<?php

declare(strict_types=1);

namespace Modules\Geo\Tests;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Geo\Models\Country;
use Tests\TestCase;

final class CountrySearchEscapeTest extends TestCase
{
    use RefreshDatabase;

    public function test_search_scope_matches_wildcards_as_typed(): void
    {
        $this->seed();

        $this->assertSame(0, Country::search('%')->count());
        $this->assertSame(0, Country::search('_')->count());
        $this->assertSame(1, Country::search('SA')->count());
    }
}
