<?php

namespace Tests\Unit;

use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class EscapeLikeTest extends TestCase
{
    public function test_wildcards_are_escaped(): void
    {
        $this->assertSame('50!%', escape_like('50%'));
        $this->assertSame('a!_b', escape_like('a_b'));
        $this->assertSame('hi!!', escape_like('hi!'));
    }

    public function test_escaped_text_matches_only_as_typed(): void
    {
        $rows    = collect(['50% off', '500 off', 'a_b', 'axb'])->map(fn ($v) => ['v' => $v]);
        $matches = fn (string $search) => $rows->filter(function ($row) use ($search) {
            return DB::selectOne("select ? like ? escape '!' as m", [$row['v'], '%'.escape_like($search).'%'])->m == 1;
        })->pluck('v')->all();

        $this->assertSame(['50% off'], $matches('50%'));
        $this->assertSame(['a_b'], $matches('a_b'));
    }
}
