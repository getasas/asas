<?php

use Illuminate\Database\Eloquent\Model;

if (! function_exists('getModel')) {
    function getModel($routeName, $model): ?Model
    {
        return $routeName ? $model::query()->find($routeName) : null;
    }
}
