<?php

declare(strict_types=1);

/*
 | Placements: the places of the app a banner can be shown in, e.g. SLIDERS_PLACEMENTS=home,category,checkout.
 | `home` is always one of them; the app asks GET /client/sliders?placement=<key> (no parameter means home).
 */
$placements = array_values(array_unique(array_filter(array_map(
    'trim',
    explode(',', 'home,'.strtolower((string) env('SLIDERS_PLACEMENTS', '')))
))));

return [
    'placements' => $placements,

    /* on: with the providers module, a provider asks for a banner and an admin approves it (approvals). */
    'provider_banners' => strtolower((string) env('SLIDERS_PROVIDER_BANNERS', 'off')),

    /* How many of one provider's banners (new or changed) may wait for approval at once. */
    'provider_pending_cap' => 5,

    'per_page' => 20,
];
