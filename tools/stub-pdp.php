<?php

declare(strict_types=1);

// A stand-in for the PDP, in which every user may read and do nothing else. tools/consumer.sh runs
// it with the web server of PHP.

if (($_SERVER['HTTP_AUTHORIZATION'] ?? null) !== 'Bearer ' . getenv('PERMIT_API_KEY')) {
    http_response_code(401);

    return;
}
$body = json_decode((string) file_get_contents('php://input'), true);
$decide = static fn(mixed $check): array => [
    'allow' => is_array($check) && ($check['action'] ?? null) === 'read',
];
$reply = match ($_SERVER['REQUEST_URI'] ?? null) {
    '/allowed' => $decide($body),
    '/allowed/bulk' => ['allow' => array_map($decide, is_array($body) ? $body : [])],
    default => null,
};
http_response_code($reply === null ? 404 : 200);
header('Content-Type: application/json');
echo json_encode($reply, JSON_THROW_ON_ERROR);
