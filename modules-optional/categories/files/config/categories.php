<?php

declare(strict_types=1);

/**
 * Lookup lists (categories module). A list is a `kind`; the admin can only use a declared kind.
 */
return [
    /*
     | The kinds of lists, comma separated in .env (CATEGORIES_KINDS=general,specialty). `general` is always one:
     | it is the list that rows made before kinds existed belong to, and what the app gets when it sends no kind.
     | A provider can add one in code with App\Support\Categories\CategoryKinds::declare('specialty').
     */
    'kinds' => array_values(array_unique(['general', ...array_filter(array_map('trim', explode(',', (string) env('CATEGORIES_KINDS', 'general'))))])),

    /*
     | What deleting an item means when no code registered that it uses items of the item's kind.
     |   allow  : the item is deleted (today's behaviour); an item used by code that did not register can be deleted too.
     |   refuse : the delete is refused, so a project has to say who uses its lists first.
     */
    'delete_unregistered' => env('CATEGORIES_DELETE_UNREGISTERED', 'allow'),
];
