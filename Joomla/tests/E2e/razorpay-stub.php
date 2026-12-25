<?php

declare(strict_types=1);

/**
 * Stands in for Razorpay during the end-to-end test: php -S 127.0.0.1:8098 razorpay-stub.php
 * It follows the parts of the public API that Kaar Booking uses. It is never packaged.
 */
$file = sys_get_temp_dir() . '/kaar-razorpay-stub.json';
$state = is_file($file) ? json_decode((string) file_get_contents($file), true) : ['orders' => [], 'payments' => []];
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$body = json_decode(file_get_contents('php://input') ?: '[]', true) ?: [];
$reply = static function (array $data, int $status = 200): never {
    http_response_code($status);
    header('Content-Type: application/json');
    exit(json_encode($data));
};
$save = static fn (array $state) => file_put_contents($file, json_encode($state), LOCK_EX);

// What the customer does in the Razorpay window.
if ($path === '/test/pay') {
    $order = $state['orders'][$body['order_id']] ?? $reply(['error' => 'unknown order'], 404);
    $payment = ['id' => 'pay_' . bin2hex(random_bytes(7)), 'entity' => 'payment', 'order_id' => $order['id'], 'amount' => $order['amount'], 'currency' => $order['currency'], 'status' => 'captured'];
    $state['payments'][$payment['id']] = $payment;
    $save($state);
    $reply($payment);
}

if (($_SERVER['PHP_AUTH_USER'] ?? '') !== getenv('KAAR_E2E_RAZORPAY_KEY_ID') || ($_SERVER['PHP_AUTH_PW'] ?? '') !== getenv('KAAR_RAZORPAY_KEY_SECRET')) {
    $reply(['error' => ['code' => 'BAD_REQUEST_ERROR', 'description' => 'Authentication failed']], 401);
}

if ($path === '/orders' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $order = ['id' => 'order_' . bin2hex(random_bytes(7)), 'entity' => 'order', 'amount' => (int) $body['amount'], 'currency' => $body['currency'], 'receipt' => $body['receipt'], 'status' => 'created'];
    $state['orders'][$order['id']] = $order;
    $save($state);
    $reply($order);
}

if (preg_match('~^/payments/(pay_\w+)$~', $path, $match) && isset($state['payments'][$match[1]])) {
    $reply($state['payments'][$match[1]]);
}

$reply(['error' => ['code' => 'BAD_REQUEST_ERROR', 'description' => 'Not found']], 404);
