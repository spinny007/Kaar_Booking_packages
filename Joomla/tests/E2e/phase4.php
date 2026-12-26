<?php

declare(strict_types=1);

/**
 * Runs the money journeys on the site that phase1.php has filled: deposits, balances, refunds and invoices.
 * After every step the sums on each booking are compared with its payments minus its refunds.
 * Set KAAR_E2E_URLS_TOGETHER to two addresses of the same site, separated by a comma, to send requests at the same time.
 */

namespace KaarBooking\Tests\E2e;

require __DIR__ . '/common.php';
require __DIR__ . '/Contract.php';
require dirname(__DIR__, 2) . '/vendor/autoload.php';

$typeId = (int) $value('SELECT id FROM #__kaar_vehicle_types ORDER BY id LIMIT 1') ?: exit("Run phase1.php first.\n");
$together = array_filter(explode(',', (string) getenv('KAAR_E2E_URLS_TOGETHER')));
$contract = new Contract(dirname(__DIR__, 2) . '/openapi.yaml');
$base = '/api/index.php/v1/kaar';
$api = static function (string $name, int $status, string $method, string $path, array|string $data = '', array $headers = [], string $code = '') use ($site, $base, $contract, $check): array {
    $response = (new Browser($site . $base))->json($method, $path, $data, $headers);
    $problem = $contract->problem($method, $path, $response);
    $check($name, $response->status === $status && $problem === '' && ($code === '' || $response->data()['code'] === $code), "       expected {$status} {$code}, got {$response->status}\n       {$problem}\n       " . mb_substr($response->body, 0, 1500));

    return $response->data();
};
$options = static function (array $settings) use ($sql, $value, $db): void {
    $params = $settings + (json_decode($value("SELECT params FROM #__extensions WHERE element = 'com_kaarbooking'"), true) ?: []);
    $sql("UPDATE #__extensions SET params = '" . $db->real_escape_string(json_encode($params, JSON_UNESCAPED_UNICODE)) . "' WHERE element = 'com_kaarbooking'");
};
$options(['api_rate_limit_per_minute' => 600, 'deposit_percent' => 0, 'invoice_seller_name' => '', 'invoice_seller_address' => '']);
$sql('DELETE FROM #__kaar_rate_limits');
$sql('DELETE FROM #__kaar_otp_challenges');

/** The rule of this phase: what a booking says about money always equals its payment and refund rows. */
$consistent = static function (string $when) use ($sql, $check): void {
    $wrong = $sql("SELECT b.reference, b.amount_paid, b.amount_refunded, b.payment_status, COALESCE(p.paid, 0) AS paid, COALESCE(r.refunded, 0) AS refunded FROM #__kaar_bookings b
        LEFT JOIN (SELECT booking_id, SUM(amount) AS paid FROM #__kaar_payments WHERE status IN ('captured', 'verified') GROUP BY booking_id) p ON p.booking_id = b.id
        LEFT JOIN (SELECT p2.booking_id, SUM(r2.amount) AS refunded FROM #__kaar_refunds r2 INNER JOIN #__kaar_payments p2 ON p2.id = r2.payment_id WHERE r2.status <> 'failed' GROUP BY p2.booking_id) r ON r.booking_id = b.id
        WHERE b.amount_paid <> COALESCE(p.paid, 0) OR b.amount_refunded <> COALESCE(r.refunded, 0) OR (b.payment_status = 'unpaid') <> (COALESCE(p.paid, 0) = 0)
           OR (b.payment_status = 'paid') <> (COALESCE(p.paid, 0) > 0 AND COALESCE(p.paid, 0) - COALESCE(r.refunded, 0) >= b.total_amount - b.price_reduction AND COALESCE(p.paid, 0) > COALESCE(r.refunded, 0))");
    $over = $sql("SELECT p.id FROM #__kaar_payments p INNER JOIN #__kaar_refunds r ON r.payment_id = p.id AND r.status <> 'failed' GROUP BY p.id, p.amount HAVING SUM(r.amount) > p.amount");
    $check("payments minus refunds match every booking: {$when}", $wrong === [] && $over === [], print_r([$wrong, $over], true));
};
$consistent('at the start');

$sql("DELETE FROM #__users WHERE email IN ('nila@example.test')");
$api('code', 202, 'POST', '/auth/challenge', ['email' => 'nila@example.test']);
preg_match('/\b\d{6}\b/', (string) ($message('nila@example.test', 'verification code')['Text'] ?? ''), $code);
$nila = ['Authorization: Bearer ' . $api('sign in', 200, 'POST', '/auth/verify', ['email' => 'nila@example.test', 'otp' => $code[0] ?? '', 'deviceName' => 'Test', 'dateOfBirth' => '1990-01-01'])['data']['accessToken']];
$zone = new \DateTimeZone($config->offset);
$days = 100;
/** A new booking of the same customer, on its own day so that vehicles are free. */
$book = static function () use ($api, $nila, $sql, $value, $zone, &$days, $typeId): array {
    $days += 3;
    $sql("UPDATE #__kaar_bookings SET created = created - INTERVAL 2 HOUR WHERE source = 'flutter_customer'");
    $depart = (new \DateTimeImmutable("+{$days} days", $zone))->setTime(9, 0)->format(DATE_ATOM);
    $reference = $api('booking', 201, 'POST', '/bookings', ['serviceType' => 'outstation_one_way', 'origin' => 'Srinagar', 'destination' => 'Sonamarg', 'departureAt' => $depart, 'vehicleTypeId' => $typeId, 'phone' => '9845000009'], $nila)['data']['reference'];

    return [$reference, (int) $value("SELECT id FROM #__kaar_bookings WHERE reference = '{$reference}'")];
};
$price = ['baseFare' => 10000, 'days' => 1, 'taxPercent' => 5];
$quote = static fn (int $id, float $deposit = 0, array $change = []): string => $act($id, 'quote', ['price' => $change + $price, 'valid_hours' => 48, 'deposit_percent' => $deposit])->text();
$state = static fn (int $id): string => $value("SELECT CONCAT_WS('/', status, payment_status, COALESCE(attention_code, 'none')) FROM #__kaar_bookings WHERE id = {$id}");
$detail = static fn (string $reference): array => $api("details of {$reference}", 200, 'GET', '/bookings/' . $reference, '', $nila)['data'];
$pay = static fn (string $orderId): array => (new Browser($stub))->json('POST', '/test/pay', ['order_id' => $orderId])->data();
$secret = $env('KAAR_RAZORPAY_WEBHOOK_SECRET');
$run = bin2hex(random_bytes(3));
$events = 0;
$event = static function (string $name, string $type, array $entity, int $status = 200) use ($api, $secret, $run, &$events): array {
    $raw = json_encode(['event' => $type, 'payload' => [strtok($type, '.') => ['entity' => $entity]]]);

    return $api($name, $status, 'POST', '/payments/razorpay/webhook', $raw, ['X-Razorpay-Signature: ' . hash_hmac('sha256', $raw, $secret), 'X-Razorpay-Event-Id: evt4_' . $run . '_' . ++$events]);
};
/** Pays online the way the app does, then lets the event arrive as well. */
$payOnline = static function (string $reference, string $choice = '') use ($api, $nila, $pay, $env, $event): array {
    $order = $api('order ' . $choice, 201, 'POST', '/payments/razorpay/order', ['bookingReference' => $reference] + ($choice ? ['choice' => $choice] : []), $nila)['data'];
    $payment = $pay($order['orderId']);
    $api('  paid', 200, 'POST', '/payments/razorpay/verify', ['razorpay_order_id' => $order['orderId'], 'razorpay_payment_id' => $payment['id'], 'razorpay_signature' => hash_hmac('sha256', $order['orderId'] . '|' . $payment['id'], $env('KAAR_RAZORPAY_KEY_SECRET'))], $nila);
    $event('  event too', 'payment.captured', $payment);

    return $payment;
};
$rowOf = static fn (string $paymentId): int => (int) $value("SELECT id FROM #__kaar_payments WHERE provider_payment_id = '{$paymentId}'");
$refund = static fn (int $id, int $paymentRow, string $amount, array $more = []): string => $act($id, 'refund', ['payment_id' => $paymentRow, 'amount' => $amount, 'reason' => 'Test reason'] + $more)->text();
$next = static fn (string $mode): Browser => (new Browser($stub))->json('POST', '/test/next-refund', ['mode' => $mode]);
$refunds = static fn (int $id): string => $value("SELECT GROUP_CONCAT(r.status, ':', r.amount ORDER BY r.id) FROM #__kaar_refunds r INNER JOIN #__kaar_payments p ON p.id = r.payment_id WHERE p.booking_id = {$id}");
$see = static fn (string $name, string $text, string ...$parts) => array_map(static fn (string $part) => $check($name . ': "' . $part . '"', str_contains($text, $part), mb_substr($text, 0, 3000)), $parts);
$refundMails = static fn (string $reference): int => count(array_filter((new Browser($mail))->get('/api/v1/messages?limit=200')->data()['messages'], static fn (array $item): bool => str_contains($item['Subject'], 'Your refund for ' . $reference)));

echo "Deposit, then the balance\n";
[$ref, $id] = $book();
$see('quote with a deposit', $quote($id, 30), 'Waiting for ₹3,150.00');
$link = $link($mailed('nila@example.test', 'Your price for', '₹10,500.00', 'deposit of ₹3,150.00', '₹7,350.00 can be paid later'));
$trip = (new Browser($site))->get($link)->text();
$see('customer page', $trip, 'Pay the deposit and we will confirm', 'Pay deposit of ₹3,150.00', 'Pay everything, ₹10,500.00');
$now = $detail($ref);
$check('app gets both amounts', array_column($now['paymentChoices'], 'code') === ['deposit', 'full'] && $now['paymentChoices'][0]['total']['amount'] === 315000 && $now['quote']['deposit']['amount'] === 315000 && $now['balance']['amount'] === 1050000, print_r($now, true));
$api('an amount that is not offered', 409, 'POST', '/payments/razorpay/order', ['bookingReference' => $ref, 'choice' => 'balance'], $nila, 'not_payable');
$deposit = $payOnline($ref);
$check('deposit does not mark it as paid', $deposit['amount'] === 315000 && $state($id) === 'paid_pending_confirmation/part_paid/none', $state($id));
$mailed('nila@example.test', 'We received your payment', '₹3,150.00', '₹7,350.00 is still to pay');
$mailed('office@example.test', 'Paid: ' . $ref, '₹3,150.00');
$consistent('after the deposit');
$check('office can confirm', str_contains($act($id, 'assign', ['vehicle_id' => 1, 'driver_id' => 1])->text(), 'confirmed and assigned'), $admin->text());
$see('  and sees what is open', $admin->text(), '₹7,350.00 still to pay');
$mailed('nila@example.test', 'Your trip is confirmed', '₹7,350.00 is still to pay');
$see('customer page offers the balance', (new Browser($site))->get($link)->text(), 'Still to pay: ₹7,350.00', 'Pay online');
$check('app offers the balance', array_column($detail($ref)['paymentChoices'], 'code') === ['balance'] && $detail($ref)['paid']['amount'] === 315000);
$see('part of the balance in cash', $act($id, 'recordPayment', ['payment_reference' => "CASH-{$run}", 'amount' => '350'])->text(), 'payment was recorded', 'Still to pay ₹7,000.00');
$see('more than the balance is refused', $act($id, 'recordPayment', ['payment_reference' => "CASH-{$run}-2", 'amount' => '7000.01'])->text(), 'up to ₹7,000.00');
$see('same reference is refused', $act($id, 'recordPayment', ['payment_reference' => "CASH-{$run}", 'amount' => '10'])->text(), 'already recorded');
$rest = $payOnline($ref, 'balance');
$check('balance completes the payment and the trip stays assigned', $rest['amount'] === 700000 && $state($id) === 'allocated/paid/none' && $detail($ref)['paymentChoices'] === [], $state($id));
$mailed('office@example.test', 'Payment for ' . $ref, '₹7,000.00', 'paid in full');
$api('nothing more can be paid', 409, 'POST', '/payments/razorpay/order', ['bookingReference' => $ref], $nila, 'not_payable');
$consistent('after the balance');

echo "Half and half\n";
[$halfRef, $halfId] = $book();
$quote($halfId, 50);
$one = $payOnline($halfRef, 'deposit');
$two = $payOnline($halfRef, 'balance');
$check('equal amounts use two orders', $one['order_id'] !== $two['order_id'] && $one['amount'] === $two['amount'] && $state($halfId) === 'paid_pending_confirmation/paid/none', $state($halfId));

echo "Price reduction and invoice\n";
$see('refund lowers the price', $refund($id, $rowOf($rest['id']), '1050', ['reduce_price' => 1]), 'refund was saved', 'Price reduction -₹1,050.00', 'Given back -₹1,050.00', 'Still to pay ₹0.00');
$check('  still paid in full', $state($id) === 'allocated/paid/none', $state($id));
$mailed('nila@example.test', 'Your refund for ' . $ref, '₹1,050.00');
$see('  customer sees it', (new Browser($site))->get($link)->text(), '₹9,450.00', 'Refund ₹1,050.00');
$consistent('after a price reduction');
$api('no invoice yet', 404, 'GET', "/bookings/{$ref}/invoice", '', $nila, 'no_invoice');
$see('no invoice before the trip is over', $act($id, 'invoice', ['buyer' => ['name' => 'Nila']])->text(), 'Enter your business name');
$options(['invoice_seller_name' => 'Kaar & Sons', 'invoice_seller_address' => "1 Boulevard\nSrinagar", 'invoice_seller_tax_id' => '01TESTS0000A1Z5', 'invoice_prefix' => 'KB', 'invoice_first_month' => 4, 'invoice_service_code' => '9964', 'invoice_note' => 'Thank you']);
$see('  even with the details', $act($id, 'invoice', ['buyer' => ['name' => 'Nila']])->text(), 'after the trip is completed');
$act($id, 'changeStatus', ['status' => 'in_progress']);
$act($id, 'changeStatus', ['status' => 'completed']);
$see('invoice', $act($id, 'invoice', ['buyer' => ['name' => 'Nila <b>Devi</b>', 'address' => '2 Lake Road', 'taxId' => '']])->text(), 'The invoice was issued');
$year = (int) date('Y') - ((int) date('n') < 4 ? 1 : 0);
$number = sprintf('KB/%02d-%02d/0001', $year % 100, ($year + 1) % 100);
$invoice = $api('invoice in the app', 200, 'GET', "/bookings/{$ref}/invoice", '', $nila)['data'];
$check('  number and amounts', $invoice['number'] === $number && $invoice['total']['amount'] === 945000 && $invoice['beforeTax']['amount'] === 900000 && $invoice['tax']['amount'] === 45000 && array_sum(array_map(static fn (array $line): int => $line['total']['amount'], $invoice['lines'])) === 900000, print_r($invoice, true));
$page = (new Browser($site))->get(preg_replace('/view=trip/', 'view=invoice', $link));
$see('  customer opens it', $page->text(), $number, 'Kaar & Sons', '01TESTS0000A1Z5', 'Price reduction -₹1,000.00', 'Tax (5%) ₹450.00', 'Total ₹9,450.00', 'Thank you');
$check('  text from people is shown as text', str_contains($page->body, 'Nila &lt;b&gt;Devi') && !str_contains($page->body, '<b>Devi'));
$check('  only with the right link', (new Browser($site))->get('/index.php?option=com_kaarbooking&view=invoice&ref=' . $ref)->status === 404);
$see('  office opens it', $admin->get('?option=com_kaarbooking&view=invoice&tmpl=component&id=' . $id)->text(), $number, 'Total ₹9,450.00');
$mailed('nila@example.test', 'Your invoice for ' . $ref);
$see('only one invoice', $act($id, 'invoice', ['buyer' => ['name' => 'Someone else']])->text(), 'already has an invoice');
$options(['invoice_seller_name' => 'New name']);
$check('later changes do not alter it', $api('invoice again', 200, 'GET', "/bookings/{$ref}/invoice", '', $nila)['data'] === $invoice);
$refund($id, $rowOf($deposit['id']), '50', ['reduce_price' => 1]);
$check('reducing the price afterwards asks for a credit note', $state($id) === 'completed/paid/credit_note_due', $state($id));
$consistent('after the invoice');

echo "Refunds that go wrong\n";
[$ref, $id] = $book();
$quote($id);
$payment = $payOnline($ref);
$row = $rowOf($payment['id']);
$see('more than was paid', $refund($id, $row, '10500.01'), 'up to ₹10,500.00');
$see('nothing', $refund($id, $row, '0'), 'up to ₹10,500.00');
$see('not a number', $refund($id, $row, 'abc'), 'up to ₹10,500.00');
$see('payment of another booking', $refund($id, $rowOf($one['id']), '10'), 'Choose a payment of this booking');
$check('  none of them left a trace', $refunds($id) === '');
$act($id, 'changeStatus', ['status' => 'cancelled', 'reason' => 'Snow']);
$check('cancelled and paid needs a refund', $state($id) === 'cancelled/paid/refund_due');
$check('  app shows nothing left to pay', $detail($ref)['balance']['amount'] === 0 && $detail($ref)['paid']['amount'] === 1050000);
$next('refuse');
$see('provider refuses', $refund($id, $row, '10500'), 'Razorpay refused the refund', 'does not have enough balance');
$check('  money counts as kept again', $state($id) === 'cancelled/paid/refund_failed' && $refunds($id) === 'failed:10500.00', $state($id) . $refunds($id));
$consistent('after a refused refund');
$next('lost-after');
$see('answer lost after the refund was made', $refund($id, $row, '4000'), 'Razorpay did not answer');
$check('  is remembered', $state($id) === 'cancelled/part_refunded/refund_unconfirmed' && str_ends_with($refunds($id), 'created:4000.00'), $state($id) . $refunds($id));
$see('  the same money cannot be refunded twice', $refund($id, $row, '10500'), 'up to ₹6,500.00');
$last = static fn (int $id): int => (int) $value("SELECT MAX(r.id) FROM #__kaar_refunds r INNER JOIN #__kaar_payments p ON p.id = r.payment_id WHERE p.booking_id = {$id}");
$see('  checking finds it', $act($id, 'checkRefund', ['refund_id' => $last($id)])->text(), 'The refund is up to date');
$check('  and it was made once', $state($id) === 'cancelled/part_refunded/none' && str_ends_with($refunds($id), 'processed:4000.00'), $state($id) . $refunds($id));
$next('lost-before');
$refund($id, $row, '1500');
$see('request lost before the refund was made', $act($id, 'checkRefund', ['refund_id' => $last($id)])->text(), 'The refund is up to date');
$made = array_values(array_filter(json_decode(file_get_contents(sys_get_temp_dir() . '/kaar-razorpay-stub.json'), true)['refunds'], static fn (array $refund): bool => $refund['payment_id'] === $payment['id']));
$check('  checking sends it once', array_column($made, 'amount') === [400000, 150000] && str_ends_with($refunds($id), 'processed:1500.00'), print_r($made, true));
$consistent('after lost answers');
$mails = $refundMails($ref);
$next('pending');
$refund($id, $row, '5000');
$check('slow refund', str_ends_with($refunds($id), 'pending:5000.00') && $detail($ref)['refunds'][2]['status'] === 'pending' && $state($id) === 'cancelled/refunded/none', $state($id));
$slow = array_values(array_filter(json_decode(file_get_contents(sys_get_temp_dir() . '/kaar-razorpay-stub.json'), true)['refunds'], static fn (array $refund): bool => $refund['payment_id'] === $payment['id'] && $refund['status'] === 'pending'))[0];
$event('created event after the answer', 'refund.created', $slow);
$event('processed event', 'refund.processed', ['status' => 'processed'] + $slow);
$event('processed event again', 'refund.processed', ['status' => 'processed'] + $slow);
$event('failed event arriving late', 'refund.failed', ['status' => 'failed'] + $slow);
$check('  processed is final', str_ends_with($refunds($id), 'processed:5000.00') && $state($id) === 'cancelled/refunded/none');
$check('  customer got one message', $refundMails($ref) === $mails + 1);
$check('nothing is left to refund', !str_contains($admin->get('?option=com_kaarbooking&view=booking&id=' . $id)->body, 'booking.refund'));
$consistent('after a slow refund');

echo "Refund made on the Razorpay website\n";
$row2 = $rowOf($two['id']);
$outside = ['id' => 'rfnd_out' . $run, 'payment_id' => $two['id'], 'amount' => 100000, 'currency' => 'INR', 'notes' => [], 'status' => 'processed'];
$event('processed before created', 'refund.processed', $outside);
$event('  created afterwards', 'refund.created', $outside);
$check('  is recorded once', $refunds($halfId) === 'processed:1000.00' && $detail($halfRef)['balance']['amount'] === 100000, $refunds($halfId));
$event('  bank sends it back', 'refund.failed', ['id' => 'rfnd_bad' . $run, 'status' => 'failed'] + $outside);
$check('  only the failed one is dropped', $refunds($halfId) === 'processed:1000.00,failed:1000.00' && $state($halfId) === 'paid_pending_confirmation/part_refunded/refund_failed', $refunds($halfId) . $state($halfId));
$event('refund of another shop is accepted and ignored', 'refund.processed', ['id' => 'rfnd_x', 'payment_id' => 'pay_elsewhere'] + $outside);
$event('refund without an amount is not recorded', 'refund.processed', ['id' => 'rfnd_y', 'amount' => 0] + $outside, 500);
$consistent('after outside refunds');

echo "Wrong and double payments\n";
[$ref, $id] = $book();
$quote($id);
$old = $api('order at the first price', 201, 'POST', '/payments/razorpay/order', ['bookingReference' => $ref], $nila)['data'];
$quote($id, 0, ['baseFare' => 12000]);
$event('customer pays the old price', 'payment.captured', $first = $pay($old['orderId']));
$check('  is not enough', $state($id) === 'pending_payment/part_paid/payment_mismatch' && $detail($ref)['paymentChoices'] === [['code' => 'balance', 'total' => ['amount' => 210000, 'currency' => 'INR']]], $state($id));
$see('  a lower price than was paid needs a refund first', $quote($id, 0, ['baseFare' => 5000]), 'already paid this much');
$payOnline($ref);
$check('  the difference settles it', str_starts_with($state($id), 'paid_pending_confirmation/paid/'), $state($id));
$event('the first order is paid again', 'payment.captured', $second = $pay($old['orderId']));
$check('  is a double payment', $state($id) === 'paid_pending_confirmation/paid/duplicate_payment', $state($id));
$see('  office sees the surplus', $admin->get('?option=com_kaarbooking&view=booking&id=' . $id)->text(), 'Paid too much ₹10,500.00');
$refund($id, $rowOf($second['id']), '10500');
$check('  refund clears the warning', $state($id) === 'paid_pending_confirmation/paid/none', $state($id));
$consistent('after a double payment');

echo "Money returned by the office\n";
[$ref, $id] = $book();
$quote($id, 20);
$act($id, 'recordPayment', ['payment_reference' => "UPI-{$run}", 'amount' => '500']);
$check('half a deposit is not enough', $state($id) === 'pending_payment/part_paid/none' && $detail($ref)['paymentChoices'][0]['total']['amount'] === 160000, $state($id));
$act($id, 'recordPayment', ['payment_reference' => "UPI-{$run}-2", 'amount' => '1600']);
$check('  the rest is', $state($id) === 'paid_pending_confirmation/part_paid/none', $state($id));
$row = $rowOf("UPI-{$run}-2");
$see('reference is needed', $refund($id, $row, '1600'), 'Enter the reference of the money you sent back');
$see('refund by hand', $refund($id, $row, '600', ['refund_reference' => "BACK-{$run}"]), 'refund was saved', "BACK-{$run}");
$see('  not twice', $refund($id, $row, '600', ['refund_reference' => "BACK-{$run}"]), 'refund reference is already recorded');
$check('  the balance grows again', $detail($ref)['balance']['amount'] === 900000 && $state($id) === 'paid_pending_confirmation/part_refunded/none', $state($id));
$asks = $api('customer asks to cancel', 200, 'POST', "/bookings/{$ref}/cancel", '', $nila)['data'];
$check('  and is not asked for money meanwhile', $asks['cancellationRequested'] && $asks['paymentChoices'] === []);
$consistent('after money returned by hand');

echo "Permission\n";
$guest = new Browser($site . '/administrator/index.php');
$guest->get('');
$check('refund needs a sign-in', !str_contains($guest->post('?option=com_kaarbooking&task=booking.refund', ['id' => $id, 'version' => 1, 'payment_id' => $row, 'amount' => '1', 'reason' => 'x', $guest->token() => 1])->text(), 'refund was saved') && $refunds($id) === 'processed:600.00');

if (count($together) > 1) {
    echo "At the same moment\n";
    $curl = static function (array $requests): array {
        $multi = curl_multi_init();
        array_walk($requests, static fn ($handle) => curl_multi_add_handle($multi, $handle));

        do {
            curl_multi_exec($multi, $running);
            curl_multi_select($multi, 0.05);
        } while ($running);

        return array_map(static fn ($handle): int => curl_getinfo($handle, CURLINFO_RESPONSE_CODE), $requests);
    };
    $post = static function (string $url, string $body, array $headers) {
        $handle = curl_init($url);
        curl_setopt_array($handle, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => $body, CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Accept: application/json', ...$headers], CURLOPT_RETURNTRANSFER => true]);

        return $handle;
    };

    for ($round = 1; $round <= 4; $round++) {
        [$ref, $id] = $book();
        $quote($id, 50);
        $payment = $payOnline($ref);
        $entity = ['id' => "rfnd_race{$run}{$round}", 'payment_id' => $payment['id'], 'amount' => 100000, 'currency' => 'INR', 'notes' => [], 'status' => 'processed'];
        $requests = [];

        foreach (['refund.created', 'refund.processed'] as $index => $type) {
            $raw = json_encode(['event' => $type, 'payload' => ['refund' => ['entity' => $entity]]]);
            $requests[] = $post($together[$index] . $base . '/payments/razorpay/webhook', $raw, ['X-Razorpay-Signature: ' . hash_hmac('sha256', $raw, $secret), "X-Razorpay-Event-Id: evt4r_{$run}_{$round}_{$index}"]);
        }

        $codes = $curl($requests);
        $check("two events for one refund, round {$round}", $codes === [200, 200] && $refunds($id) === 'processed:1000.00', print_r($codes, true) . $refunds($id));
    }

    $consistent('after simultaneous events');
}

// Two bookings for accessibility.mjs: a deposit that is asked for, and a balance that is open.
[, $id] = $book();
$quote($id, 30);
[$ref, $id] = $book();
$quote($id, 30);
$payOnline($ref);

$left = $value("SELECT COUNT(*) FROM #__kaar_notifications WHERE status IN ('failed', 'sending')");
$check('no message is stuck', $left === '0');
echo "\nAll {$checks} checks passed.\n";
