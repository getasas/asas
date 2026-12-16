<?php

declare(strict_types=1);

namespace Modules\Sliders\Targets;

/** A kind of in-app record a banner can open. A link to another module registers one (links/<module>/). */
interface BannerTarget
{
    /** What the API calls it (`target_type`) and what the app switches on, e.g. `offer`. */
    public function alias(): string;

    public function exists(int $id): bool;

    /**
     * Of these ids, the ones a customer may open now. A banner whose record is not among them is not shown.
     *
     * @param  list<int>  $ids
     * @return list<int>
     */
    public function visible(array $ids): array;

    public function ownedBy(int $id, int $providerId): bool;
}
