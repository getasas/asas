<?php

if (! function_exists('generate_unique_code')) {
    function generate_unique_code($length, $model, $col = 'code', $type = 'numbers', $letter_type = 'all'): string
    {
        if ($type == 'numbers') {
            $characters = '0123456789';
        } else {
            match ($letter_type) {
                'lower' => $characters = '0123456789abcdefghijklmnopqrstuvwxyz',
                'upper' => $characters = '0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZ',
                default => $characters = '0123456789abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ',
            };
        }

        $generate_random_code = '';
        $charactersLength     = strlen($characters);
        for ($i = 0; $i < $length; $i++) {
            $generate_random_code .= $characters[rand(0, $charactersLength - 1)];
        }

        if ($model::where($col, $generate_random_code)->exists()) {
            generate_unique_code($length, $model, $col, $type);
        }

        return $generate_random_code;
    }
}
