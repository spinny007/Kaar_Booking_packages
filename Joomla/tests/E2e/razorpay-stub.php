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
    // The signature is what the payment window hands to the website or the app.
    $reply($payment + ['signature' => hash_hmac('sha256', $order['id'] . '|' . $payment['id'], (string) getenv('KAAR_RAZORPAY_KEY_SECRET'))]);
}

// What happens to the next refund: refuse, lost-before, lost-after or pending.
if ($path === '/test/next-refund') {
    $state['next'] = $body['mode'];
    $save($state);
    $reply($body);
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

if (preg_match('~^/payments/(pay_\w+)/refunds?$~', $path, $match) && isset($state['payments'][$match[1]])) {
    $all = array_values(array_filter($state['refunds'] ?? [], static fn (array $refund): bool => $refund['payment_id'] === $match[1]));
    $_SERVER['REQUEST_METHOD'] === 'GET' && $reply(['entity' => 'collection', 'count' => count($all), 'items' => $all]);
    $key = $_SERVER['HTTP_X_REFUND_IDEMPOTENCY'] ?? '';
    $mode = $state['next'] ?? '';
    $state['next'] = '';
    $save($state);
    $error = static fn (string $text) => $reply(['error' => ['code' => 'BAD_REQUEST_ERROR', 'description' => $text]], 400);
    preg_match('/^[\w-]{10,}$/', $key) || $error('The idempotency key is not valid.');
    $mode === 'refuse' && $error('Your account does not have enough balance to carry out the refund operation.');
    $mode === 'lost-before' && $reply([], 502);

    if (isset($state['refunds'][$key])) {
        $state['refunds'][$key]['amount'] === (int) $body['amount'] || $error('Different request body with the same key.');
        $reply($state['refunds'][$key]);
    }

    (int) $body['amount'] + array_sum(array_column($all, 'amount')) > $state['payments'][$match[1]]['amount'] && $error('The total refund amount is greater than the refund payment amount');
    $refund = ['id' => 'rfnd_' . bin2hex(random_bytes(7)), 'entity' => 'refund', 'amount' => (int) $body['amount'], 'currency' => 'INR', 'payment_id' => $match[1], 'notes' => $body['notes'] ?? [], 'status' => $mode === 'pending' ? 'pending' : 'processed'];
    $state['refunds'][$key] = $refund;
    $save($state);
    $mode === 'lost-after' ? $reply([], 502) : $reply($refund);
}

if (preg_match('~^/payments/(pay_\w+)$~', $path, $match) && isset($state['payments'][$match[1]])) {
    $reply($state['payments'][$match[1]]);
}

$reply(['error' => ['code' => 'BAD_REQUEST_ERROR', 'description' => 'Not found']], 404);
