<?php

/*
 * The `php -S` router of kit ui (started by `kit ui`, engine/src/Command/UiCommand.php). Every request comes here and
 * is answered here: it never returns false, so php -S serves no file by itself. The logic is in Api and Guard.
 *
 * Settings come from the environment kit ui sets: KIT_UI_TOKEN, KIT_UI_PORT, KIT_UI_KIT_ROOT, KIT_UI_ROOTS (JSON list).
 */

declare(strict_types=1);

require_once __DIR__.'/Api.php';

use KitUi\Api;
use KitUi\Engine;
use KitUi\Guard;

header_remove('X-Powered-By');

$token = getenv('KIT_UI_TOKEN');
$port = (int) getenv('KIT_UI_PORT');
$kitRoot = getenv('KIT_UI_KIT_ROOT') ?: dirname(__DIR__, 2);
$roots = json_decode((string) getenv('KIT_UI_ROOTS'), true);
$never = json_decode((string) (getenv('KIT_UI_NEVER') ?: '[]'), true);

if (! is_string($token) || strlen($token) < 32 || $port < 1 || ! is_array($roots)) {
    http_response_code(500);
    foreach (Guard::SECURITY_HEADERS as $name => $value) {
        header($name.': '.$value);
    }
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['ok' => false, 'error' => ['code' => 'E_SERVER', 'message' => 'Start the page with `'.\KitUi\Program::command('ui').'`, not php -S directly.']]);

    return true;
}

$body = '';
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $body = (string) file_get_contents('php://input', false, null, 0, Guard::MAX_BODY + 1);
}

$api = new Api($kitRoot, array_values(array_filter($roots, 'is_string')), Api::homeFolder(), new Engine($kitRoot), never: array_values(array_filter(is_array($never) ? $never : [], 'is_string')));
$response = $api->http(new Guard($token, $port), $_SERVER, $_COOKIE, $body);

http_response_code($response['status']);
foreach ($response['headers'] as $line) {
    header($line);
}
echo $response['body'];

return true;
