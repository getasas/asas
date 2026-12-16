<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Support\Modules\ModelRelations;
use Illuminate\Database\Eloquent\Model;
use Tests\TestCase;

final class ModelRelationsTest extends TestCase
{
    public function test_unregistered_relation_is_absent(): void
    {
        $this->assertFalse(ModelRelations::has(RelationsProbeChild::class, 'no_such_relation'));
        $this->assertFalse((new RelationsProbeChild)->isRelation('no_such_relation'));
    }

    public function test_registry_adds_a_relation_to_a_core_model(): void
    {
        ModelRelations::add(RelationsProbeChild::class, 'probe_relation', fn (RelationsProbeChild $c) => $c->belongsTo(RelationsProbeParent::class, 'parent_id'));

        $this->assertTrue(ModelRelations::has(RelationsProbeChild::class, 'probe_relation'));
        $this->assertTrue((new RelationsProbeChild)->isRelation('probe_relation'));
    }

    public function test_existing_drops_optional_paths_that_nobody_registered(): void
    {
        $paths = ['translations', 'never.translations', 'never_either'];

        $this->assertSame(['translations'], ModelRelations::existing(RelationsProbeChild::class, $paths, ['never', 'never_either']));
    }
}

/** Test-only models, so the shell test does not depend on any layer's model. */
final class RelationsProbeChild extends Model {}

final class RelationsProbeParent extends Model {}
