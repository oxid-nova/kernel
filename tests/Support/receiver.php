<?php

// A merchant application for the tests, served by the web server of PHP ("php -S"). It writes each
// request to the file that RECEIVER_LOG names, and answers as the path of the request says:
//
//   /events          accepts each event
//   /refuse          accepts no event
//   /slow            accepts each event after 2 seconds
//   /fail-first/<n>  refuses the first <n> requests, then accepts
//   /verified        accepts an event only with a valid signature for the key in the file RECEIVER_KEY_FILE

declare(strict_types=1);

$log = (string) getenv('RECEIVER_LOG');
$uri = $_SERVER['REQUEST_URI'] ?? null;
$path = (string) parse_url(is_string($uri) ? $uri : '/', PHP_URL_PATH);
$body = (string) file_get_contents('php://input');
$header = $_SERVER['HTTP_X_PLATFORM_SIGNATURE'] ?? null;
$signature = is_string($header) ? $header : '';
$earlier = substr_count(is_file($log) ? (string) file_get_contents($log) : '', json_encode($path) . ',');
$entry = ['path' => $path, 'signature' => $signature, 'body' => $body];
file_put_contents($log, json_encode($entry) . "\n", FILE_APPEND | LOCK_EX);

$key = (string) @file_get_contents((string) getenv('RECEIVER_KEY_FILE'));
$accepted = match (true) {
    $path === '/events' => true,
    $path === '/slow' => sleep(2) === 0,
    str_starts_with($path, '/fail-first/') => $earlier >= (int) basename($path),
    $path === '/verified' => $key !== '' && hash_equals('sha256=' . hash_hmac('sha256', $body, $key), $signature),
    default => false,
};
http_response_code($accepted ? 204 : 503);
