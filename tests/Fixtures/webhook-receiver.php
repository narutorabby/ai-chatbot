<?php

$body = file_get_contents('php://input');
$event = json_decode($body, true);
$id = $_SERVER['HTTP_X_TRAILCASE_EVENT_ID'] ?? '';
$timestamp = $_SERVER['HTTP_X_TRAILCASE_TIMESTAMP'] ?? '';
$signature = $_SERVER['HTTP_X_TRAILCASE_SIGNATURE'] ?? '';
$secret = getenv('SUPPORT_WEBHOOK_SECRET');

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || ! $secret || ! ctype_digit($timestamp)
    || abs(time() - (int) $timestamp) > 300 || ! preg_match('/^[a-f0-9-]{36}$/D', $id)
    || ($event['id'] ?? null) !== $id || ($event['type'] ?? null) !== 'support.escalated'
    || ! hash_equals('sha256='.hash_hmac('sha256', $timestamp.'.'.$body, $secret), $signature)) {
    http_response_code(401);

    return;
}

$file = sys_get_temp_dir().'/trailcase-webhook-'.$id;
$firstAttempt = @fopen($file, 'x');
if ($firstAttempt !== false) {
    fclose($firstAttempt);
    error_log("Verified {$id} - simulated HTTP 503");
    http_response_code(503);

    return;
}

error_log("Verified {$id} - HTTP 204");
http_response_code(204);
