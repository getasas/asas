<?php

# Loaded by composer (autoload.files). Loads every helper file in this folder in file-name order,
# so a layer that is copied in brings its helpers as a new file and composer.json is never edited.

foreach (glob(__DIR__.'/*.php') ?: [] as $helpers) {
    if ($helpers !== __FILE__) {
        require_once $helpers;
    }
}
