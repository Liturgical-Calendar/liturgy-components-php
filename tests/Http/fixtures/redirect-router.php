<?php

/**
 * Router for PHP's built-in server, used by FileGetContentsClientRedirectTest.
 *
 * - /redirect and any path ending in /go, with ?to=<url>&code=<status>, answer
 *   with that redirect
 * - /loop redirects to itself
 * - anything else echoes the request as JSON: method, the credential headers
 *   that arrived, and the body
 */

$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);

if ($path === '/redirect' || str_ends_with((string) $path, '/go')) {
    header('Location: ' . (string) ( $_GET['to'] ?? '/echo' ), true, (int) ( $_GET['code'] ?? 302 ));
    echo 'redirecting';
    return true;
}

if ($path === '/loop') {
    header('Location: /loop', true, 302);
    return true;
}

$headers = array_change_key_case(getallheaders(), CASE_LOWER);
header('Content-Type: application/json');
echo json_encode([
    'path'          => $path,
    'method'        => $_SERVER['REQUEST_METHOD'] ?? null,
    'x-api-key'     => $headers['x-api-key'] ?? null,
    'authorization' => $headers['authorization'] ?? null,
    'cookie'        => $headers['cookie'] ?? null,
    'content-type'  => $headers['content-type'] ?? null,
    'body'          => file_get_contents('php://input'),
]);
return true;
