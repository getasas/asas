<?php

use Illuminate\Support\Facades\Log;

if (! function_exists('log_activity')) {
    function log_activity(string $class, $data, string $level = 'info'): void
    {
        $separator = str_repeat('=', 120);

        $formattedData = is_array($data) || is_object($data)
            ? json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)
            : (string) $data;

        if (in_array($level, ['info', 'debug', 'warning', 'error', 'critical'], true)) {
            Log::$level($separator);
            Log::$level("$class => $formattedData");
            Log::$level($separator);
        } else {
            Log::info($separator);
            Log::info("$class => $formattedData");
            Log::info($separator);
        }
    }
}
