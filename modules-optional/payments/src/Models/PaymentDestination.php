<?php

declare(strict_types=1);

namespace Modules\Payments\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * A split destination (a seller's id at the gateway) as the ledger's account owner. Created on first use by the
 * payment poster. `owner` optionally points to the project's own seller model; linking later changes nothing in the ledger.
 */
class PaymentDestination extends Model
{
    protected $guarded = ['*'];

    public function owner(): MorphTo
    {
        return $this->morphTo();
    }

    /** Point this destination to the project's seller model (a saved model with a morph alias). */
    public function linkTo(Model $seller): self
    {
        $this->forceFill(['owner_type' => $seller->getMorphClass(), 'owner_id' => $seller->getKey()])->save();

        return $this;
    }
}
