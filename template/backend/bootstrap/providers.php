<?php

# Every app/Providers/*ServiceProvider.php is registered, in file-name order, so a layer that is
# copied in brings its provider as a new file and this list is never edited.
# (php artisan make:provider cannot add itself here; it does not need to.)

$providers = array_map(
    fn (string $file): string => 'App\\Providers\\'.basename($file, '.php'),
    glob(__DIR__.'/../app/Providers/*ServiceProvider.php') ?: [],
);

# Telescope is a require-dev package: its provider cannot even be loaded in a --no-dev install.
if (! class_exists(\Laravel\Telescope\TelescopeApplicationServiceProvider::class)) {
    $providers = array_values(array_diff($providers, ['App\\Providers\\TelescopeServiceProvider']));
}

return $providers;
