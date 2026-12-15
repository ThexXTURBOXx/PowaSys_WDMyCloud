<?php

require_once __DIR__.'/config.php';

function powasys_require_api_token(bool $requireWrites = false): void
{
    global $settings;

    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') {
        http_response_code(204);
        exit;
    }

    $authorization = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '';

    if ($authorization === '' && function_exists('getallheaders')) {
        $headers = getallheaders();

        if (is_array($headers)) {
            foreach ($headers as $name => $value) {
                if (strcasecmp($name, 'Authorization') === 0) {
                    $authorization = $value;
                    break;
                }
            }
        }
    }

    $token         = '';

    if (is_string($authorization)
        && preg_match('/\ABearer ([A-Za-z0-9._~-]{16,255})\z/i', $authorization, $matches)) {
        $token = $matches[1];
    }

    $tokenHash = hash('sha256', $token);
    $valid     = false;
    $matchedToken = null;

    foreach ($settings['apiTokens'] as $apiToken) {
        if (hash_equals($apiToken['hash'], $tokenHash)) {
            $valid = true;
            $matchedToken ??= $apiToken;
        }
    }

    if ($valid) {
        if ($requireWrites && !$matchedToken['allowWrites']) {
            http_response_code(403);
            header('Content-Type: application/json; charset=utf-8');
            header('Cache-Control: no-store');

            echo json_encode(['error' => 'This token does not allow write access.']);
            exit;
        }

        return;
    }

    http_response_code(401);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    header('WWW-Authenticate: Bearer realm="PowaSys API"');

    echo json_encode(['error' => 'A valid bearer token is required.']);
    exit;
}
