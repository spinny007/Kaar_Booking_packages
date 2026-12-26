<?php

declare(strict_types=1);

/**
 * Runs the API journeys on the site that phase1.php has filled. Every response is compared with openapi.yaml.
 * Set KAAR_E2E_URLS_TOGETHER to two addresses of the same site, separated by a comma, to send requests at the same time.
 */

namespace KaarBooking\Tests\E2e;

require __DIR__ . '/common.php';
require __DIR__ . '/Contract.php';
require dirname(__DIR__, 2) . '/vendor/autoload.php';

$typeId = (int) $value('SELECT id FROM #__kaar_vehicle_types ORDER BY id LIMIT 1');
$packageId = (int) $value('SELECT id FROM #__kaar_packages ORDER BY id LIMIT 1');
$typeId && $packageId || exit("Run phase1.php first.\n");
$together = array_filter(explode(',', (string) getenv('KAAR_E2E_URLS_TOGETHER')));
$contract = new Contract(dirname(__DIR__, 2) . '/openapi.yaml');
$base = '/api/index.php/v1/kaar';
$responses = 0;
/** Sends a request, checks it against the contract and expects a status, and an error code when there is one. */
$api = static function (string $name, int $status, string $method, string $path, array|string $data = '', array $headers = [], string $code = '') use ($site, $base, $contract, $check, &$responses): array {
    $response = (new Browser($site . $base))->json($method, $path, $data, $headers);
    $responses++;
    $problem = $contract->problem($method, $path, $response);
    $check($name, $response->status === $status && $problem === '' && ($code === '' || $response->data()['code'] === $code), "       expected {$status} {$code}, got {$response->status}\n       {$problem}\n       " . mb_substr($response->body, 0, 1500));

    return $response->data() + ['headers' => $response->headers];
};
$option = static function (string $name, int|string $setting) use ($sql, $value, $db): void {
    $params = [$name => $setting] + (json_decode($value("SELECT params FROM #__extensions WHERE element = 'com_kaarbooking'"), true) ?: []);
    $sql("UPDATE #__extensions SET params = '" . $db->real_escape_string(json_encode($params)) . "' WHERE element = 'com_kaarbooking'");
};
$option('api_rate_limit_per_minute', 600);
/** Bookings of this test made now count toward five an hour, so move them back. */
$rested = static fn () => $sql("UPDATE #__kaar_bookings SET created = created - INTERVAL 2 HOUR WHERE source = 'flutter_customer'");
$rested();
$zone = new \DateTimeZone($config->offset);
$depart = (new \DateTimeImmutable('+60 days', $zone))->setTime(9, 0);
$return = $depart->modify('+1 day')->setTime(18, 0);
$utc = static fn (\DateTimeImmutable $time): string => $time->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z');

echo "Contract file\n";
preg_match_all("/new Route\(\['(\w+)'\],'v1\/kaar(\/[^']+)'/", (string) file_get_contents(dirname(__DIR__, 2) . '/src/plugins/webservices/kaarbooking/src/Extension/KaarBooking.php'), $routes, PREG_SET_ORDER);
$routes = array_map(static fn (array $route): string => $route[1] . ' ' . preg_replace('/:(\w+)/', '{$1}', $route[2]), $routes);
$routes = array_values(array_filter($routes, static fn (string $route): bool => !preg_match('~ /(rides|driver/(offers|availability|location))~', $route)));
$described = array_keys($contract->operations());
sort($routes);
sort($described);
$check('every scheduled-booking route is described, and nothing else', $routes === $described, print_r([array_diff($routes, $described), array_diff($described, $routes)], true));

echo "Public routes\n";

foreach (['/system', '/config', '/app-layout', '/vehicle-types?limit=1', '/packages'] as $path) {
    $api($path, 200, 'GET', $path);
}

$trip = ['serviceType' => 'outstation_round_trip', 'departureAt' => $depart->format(DATE_ATOM), 'returnAt' => $return->format(DATE_ATOM), 'passengers' => 4];
$estimate = $api('estimate', 200, 'POST', '/estimates', $trip)['data'];
$check('  two days follow the price plan with tax', $estimate['days'] === 2 && $estimate['vehicles'][0]['total'] === ['amount' => 1155000, 'currency' => 'INR'] && (float) $estimate['vehicles'][0]['includedKm'] === 500.0 && $estimate['vehicles'][0]['perExtraKm']['amount'] === 2100, print_r($estimate, true));
$check('  small vehicles say so', $api('estimate for eight', 200, 'POST', '/estimates', ['passengers' => 8] + $trip)['data']['vehicles'][0]['fits'] === false);
$check('  package price counts people', $api('package estimate', 200, 'POST', '/estimates', ['packageId' => $packageId, 'passengers' => 3])['data']['package']['total']['amount'] === 1350000);

foreach ([['serviceType', ['serviceType' => 'rocket']], ['departureAt', ['departureAt' => '2027-01-10T09:00:00']], ['returnAt', ['returnAt' => $depart->modify('-1 day')->format(DATE_ATOM)]], ['returnAt', ['returnAt' => $depart->modify('+91 days')->format(DATE_ATOM)]], ['passengers', ['passengers' => 0]], ['packageId', ['packageId' => 9999]]] as [$field, $change]) {
    $check("  names the field {$field}", isset($api('wrong estimate', 422, 'POST', '/estimates', $change + $trip)['errors'][$field]));
}

echo "Sign-in and access\n";
$signIn = static function (string $email) use ($api, $message, $sql): array {
    $api("code for {$email}", 202, 'POST', '/auth/challenge', ['email' => $email]);
    preg_match('/\b\d{6}\b/', (string) ($message($email, 'verification code')['Text'] ?? ''), $code);

    return $api('  signs in', 200, 'POST', '/auth/verify', ['email' => $email, 'otp' => $code[0] ?? '', 'deviceName' => 'Test', 'dateOfBirth' => '1990-01-01'])['data'];
};
$sql("DELETE FROM #__users WHERE email IN ('leena@example.test', 'kabir@example.test', 'driver-a@example.test', 'driver-b@example.test')");
$sql('DELETE FROM #__kaar_otp_challenges');
$as = static fn (array $tokens): array => ['Authorization: Bearer ' . $tokens['accessToken']];
$session = $signIn('leena@example.test');
$leena = $as($session);
$kabir = $as($signIn('kabir@example.test'));
$api('wrong code', 401, 'POST', '/auth/verify', ['email' => 'leena@example.test', 'otp' => '000000'], [], 'invalid_code');

foreach ($contract->operations() as $name => $operation) {
    [$method, $path] = explode(' ', $name, 2);

    if (!isset($operation['security'])) {
        $api("no token: {$name}", 401, $method, str_replace('{reference}', 'KB-ANY-REFERENCE', $path), '', [], 'authentication_required');
    }

    if ($method === 'POST' && isset($operation['requestBody']['content']['application/json']) && $path !== '/payments/razorpay/webhook' && $path !== '/bookings/{reference}/cancel') {
        $api("broken JSON: {$name}", 400, $method, $path, '{bad', $leena, 'invalid_json');
    }
}

$old = $signIn('leena@example.test');
$new = $api('new tokens', 200, 'POST', '/auth/refresh', ['refreshToken' => $old['refreshToken']])['data'];
$api('  the old refresh token is refused', 401, 'POST', '/auth/refresh', ['refreshToken' => $old['refreshToken']], [], 'refresh_reuse');
$api('  and using it ended that session', 401, 'GET', '/bookings', '', $as($new));
$api('  other devices stay signed in', 200, 'GET', '/bookings', '', $leena);

echo "Profile and papers\n";
$api('profile', 200, 'GET', '/customer/profile', '', $leena);
$api('change profile', 200, 'PATCH', '/customer/profile', ['city' => 'Jammu'], $leena);
$check('  is saved', $api('profile again', 200, 'GET', '/customer/profile', '', $leena)['data']['city'] === 'Jammu');
$api('children are refused', 422, 'PATCH', '/customer/profile', ['dateOfBirth' => date('Y-m-d')], $leena, 'age_restricted');
$pdf = tempnam(sys_get_temp_dir(), 'kaar');
file_put_contents($pdf, "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF\n");
$curl = curl_init($site . $base . '/kyc/address-proof');
curl_setopt_array($curl, [CURLOPT_POSTFIELDS => ['proof' => new \CURLFile($pdf, 'application/pdf', 'proof.pdf')], CURLOPT_RETURNTRANSFER => true, CURLOPT_HTTPHEADER => ['Accept: application/json', ...$leena], CURLOPT_HEADERFUNCTION => static function ($curl, string $line) use (&$uploaded): int {
    str_contains($line, ':') && $uploaded[strtolower(strstr($line, ':', true))] = trim(substr(strstr($line, ':'), 1));

    return strlen($line);
}]);
$sent = new Browser($site);
$sent->body = (string) curl_exec($curl);
$sent->status = curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
$sent->headers = $uploaded;
$check('paper is received', $sent->status === 201 && $contract->problem('POST', '/kyc/address-proof', $sent) === '', $contract->problem('POST', '/kyc/address-proof', $sent) . $sent->body);
unlink($pdf);
$check('  only the sender sees it', count($api('papers', 200, 'GET', '/kyc', '', $leena)['data']['documents']) === 1 && $api('papers of someone else', 200, 'GET', '/kyc', '', $kabir)['data']['documents'] === []);
$api('  unverified original stays', 409, 'DELETE', '/kyc/address-proof', '', $leena, 'not_verified');
$sql("UPDATE #__kaar_documents SET status = 'verified' WHERE id = " . $sent->data()['data']['documentId']);
$api('  verified original can be deleted', 200, 'DELETE', '/kyc/address-proof', '', $leena);

echo "One request, one booking\n";
$request = $trip + ['origin' => 'Srinagar', 'destination' => 'Leh', 'vehicleTypeId' => $typeId, 'phone' => '9845000001', 'stops' => ['Kargil']];
$count = static fn (): int => (int) $value('SELECT COUNT(*) FROM #__kaar_bookings');
$before = $count();
$key = ['Idempotency-Key: leena-first-booking'];
$created = $api('booking request', 201, 'POST', '/bookings', $request, [...$leena, ...$key]);
$first = $created['data']['reference'];
$check('  Location leads to it', str_ends_with($created['headers']['location'] ?? '', '/bookings/' . $first), print_r($created['headers'], true));
$check('  the same request again returns it', $api('repeat', 201, 'POST', '/bookings', $request, [...$leena, ...$key])['data']['reference'] === $first);
$check('  the order of fields does not matter', $api('repeat in another order', 201, 'POST', '/bookings', array_reverse($request, true), [...$leena, ...$key])['data']['reference'] === $first);
$api('  a different request with this key is refused', 422, 'POST', '/bookings', ['passengers' => 2] + $request, [...$leena, ...$key], 'idempotency_key_reused');
$check('one booking exists', $count() === $before + 1);
$check('another customer may use the same key', $api('same key, other customer', 201, 'POST', '/bookings', $request, [...$kabir, ...$key])['data']['reference'] !== $first && $count() === $before + 2);
$api('unusable key', 400, 'POST', '/bookings', $request, [...$leena, 'Idempotency-Key: short'], 'invalid_idempotency_key');
$sql("UPDATE #__kaar_bookings SET departure_at = NOW() - INTERVAL 1 DAY WHERE reference = '{$first}'");
$check('a repeat after departure still returns it', $api('late repeat', 201, 'POST', '/bookings', $request, [...$leena, ...$key])['data']['reference'] === $first);
$sql("UPDATE #__kaar_bookings SET departure_at = '" . str_replace(['T', 'Z'], [' ', ''], $utc($depart)) . "' WHERE reference = '{$first}'");

/** Sends the same request to every address at the same moment. */
$race = static function (string $path, string $body, array $headers) use ($together, $base): array {
    $multi = curl_multi_init();
    $handles = [];

    foreach ($together as $url) {
        $handles[] = $handle = curl_init($url . $base . $path);
        curl_setopt_array($handle, [CURLOPT_POSTFIELDS => $body, CURLOPT_RETURNTRANSFER => true, CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Accept: application/json', ...$headers]]);
        curl_multi_add_handle($multi, $handle);
    }

    do {
        curl_multi_exec($multi, $running);
        $running && curl_multi_select($multi, 0.05);
    } while ($running);

    return array_map(static fn ($handle): array => [curl_getinfo($handle, CURLINFO_RESPONSE_CODE), json_decode((string) curl_multi_getcontent($handle), true) ?: []], $handles);
};

if (count($together) > 1) {
    for ($round = 1; $round <= 8; $round++) {
        $rested();
        $before = $count();
        $answers = $race('/bookings', json_encode($request), [...$leena, 'Idempotency-Key: at-the-same-time-' . $round]);
        $check("two at the same moment, round {$round}", array_column($answers, 0) === [201, 201] && $answers[0][1]['data']['reference'] === $answers[1][1]['data']['reference'] && $count() === $before + 1, print_r($answers, true));
    }
} else {
    echo "  SKIPPED: KAAR_E2E_URLS_TOGETHER is not set, so nothing was sent at the same moment\n";
}

$rested();
$check('time without an offset is refused', isset($api('no offset', 422, 'POST', '/bookings', ['departureAt' => '2027-06-10T09:00:00'] + $request, $leena, 'invalid_departure')['errors']['departureAt']));
$check('wrong field is named', isset($api('too many people', 422, 'POST', '/bookings', ['passengers' => 101] + $request, $leena, 'invalid_field')['errors']['passengers']));

for ($more = 1; $more <= 5; $more++) {
    $api("booking {$more} without a key", 201, 'POST', '/bookings', $request, $kabir);
}

$check('the sixth in an hour has to wait', (int) $api('sixth', 429, 'POST', '/bookings', $request, $kabir, 'too_many_requests')['headers']['retry-after'] === 3600);

echo "List\n";
$all = $api('list', 200, 'GET', '/bookings?limit=100', '', $kabir)['data'];
$walked = [];
$cursor = '';

do {
    $page = $api('page', 200, 'GET', '/bookings?limit=2' . ($cursor ? '&cursor=' . $cursor : ''), '', $kabir);
    array_push($walked, ...array_column($page['data'], 'reference'));
    $cursor = $page['meta']['pagination']['nextCursor'];
} while ($cursor);

$check('pages add up to the whole list without repeats', count($all) === 6 && $walked === array_column($all, 'reference'));
$check('filter by status', count($api('open', 200, 'GET', '/bookings?status=pending_admin_review,quoted', '', $kabir)['data']) === 6 && $api('completed', 200, 'GET', '/bookings?status=completed', '', $kabir)['data'] === []);
$api('unknown status', 422, 'GET', '/bookings?status=lost', '', $kabir, 'invalid_field');
$api('made-up cursor', 400, 'GET', '/bookings?cursor=abc', '', $kabir, 'invalid_cursor');

echo "Booking, quote and ownership\n";
$own = $api('own booking', 200, 'GET', '/bookings/' . $first, '', $leena)['data'];
$check('  has no price yet', $own['total'] === null && $own['quote'] === null && !$own['payable'] && $own['cancellation'] === 'cancel' && $own['departureAt'] === $utc($depart) && $own['stops'] === ['Kargil'], print_r($own, true));
$api('no quote yet', 404, 'GET', "/bookings/{$first}/quote", '', $leena, 'no_quote');
$id = (int) $value("SELECT id FROM #__kaar_bookings WHERE reference = '{$first}'");
$price = ['distanceKm' => 200, 'perKm' => 20, 'minKmPerDay' => 250, 'days' => 2, 'driverAllowance' => 500, 'taxPercent' => 5];
$act($id, 'quote', ['price' => $price, 'valid_hours' => 48]);
$quote = $api('quote', 200, 'GET', "/bookings/{$first}/quote", '', $leena)['data'];
$check('  lines add up to the total', array_sum(array_map(static fn (array $line): int => $line['total']['amount'], $quote['lines'])) === $quote['total']['amount'] && $quote['total']['amount'] === 1155000 && $quote['payable'], print_r($quote, true));
$check('  the booking can be paid online', $api('priced booking', 200, 'GET', '/bookings/' . $first, '', $leena)['data']['onlinePayment'] === true);

foreach ([['GET', "/bookings/{$first}", ''], ['GET', "/bookings/{$first}/quote", ''], ['POST', "/bookings/{$first}/cancel", ''], ['POST', '/payments/razorpay/order', ['bookingReference' => $first]]] as [$method, $path, $data]) {
    $api("someone else: {$method} {$path}", 404, $method, $path, $data, $kabir, 'not_found');
}

$check('  and it is not in their list', !in_array($first, $walked, true));
$phone = $value("SELECT reference FROM #__kaar_bookings WHERE source = 'phone' LIMIT 1");
$api('phone booking of someone else', 404, 'GET', '/bookings/' . $phone, '', $leena, 'not_found');

echo "Payments and events\n";
$order = $api('order', 201, 'POST', '/payments/razorpay/order', ['bookingReference' => $first], $leena)['data'];
$pay = static fn (string $orderId): array => (new Browser($stub))->json('POST', '/test/pay', ['order_id' => $orderId])->data();
$signed = static fn (array $payment): array => ['razorpay_order_id' => $payment['order_id'], 'razorpay_payment_id' => $payment['id'], 'razorpay_signature' => hash_hmac('sha256', $payment['order_id'] . '|' . $payment['id'], $env('KAAR_RAZORPAY_KEY_SECRET'))];
$event = static function (string $type, array $payment) use ($env): array {
    $raw = json_encode(['event' => $type, 'payload' => ['payment' => ['entity' => $payment]]]);

    return [$raw, 'X-Razorpay-Signature: ' . hash_hmac('sha256', $raw, $env('KAAR_RAZORPAY_WEBHOOK_SECRET'))];
};
$webhook = static function (string $name, int $status, string $type, array $payment, string $eventId, string $code = '') use ($api, $event): array {
    [$raw, $signature] = $event($type, $payment);

    return $api($name, $status, 'POST', '/payments/razorpay/webhook', $raw, [$signature, 'X-Razorpay-Event-Id: ' . $eventId], $code);
};
$state = static fn (int $id): string => $value("SELECT CONCAT(status, '/', payment_status, '/', COALESCE(attention_code, 'none')) FROM #__kaar_bookings WHERE id = {$id}");
$payments = static fn (int $id): string => $value("SELECT COUNT(*) FROM #__kaar_payments WHERE status IN ('captured', 'verified') AND booking_id = {$id}");
$run = bin2hex(random_bytes(3));
$payment = $pay($order['orderId']);
$webhook('a failed attempt first', 200, 'payment.failed', ['id' => 'pay_failed', 'status' => 'failed'] + $payment, "evt_{$run}_a");
$check('  changes nothing', $state($id) === 'pending_payment/unpaid/none');
$api('someone else cannot report the payment', 404, 'POST', '/payments/razorpay/verify', $signed($payment), $kabir, 'not_found');
$api('forged signature', 409, 'POST', '/payments/razorpay/verify', ['razorpay_signature' => str_repeat('0', 64)] + $signed($payment), $leena, 'payment_not_verified');
$webhook('captured', 200, 'payment.captured', $payment, "evt_{$run}_b");
$check('  same event again is recognised', ($webhook('repeat', 200, 'payment.captured', $payment, "evt_{$run}_b")['duplicate'] ?? false) === true);
$webhook('  same payment in a new event', 200, 'payment.captured', $payment, "evt_{$run}_c");
$webhook('  failure arriving late', 200, 'payment.failed', $payment, "evt_{$run}_d");
$api('  app reports it last', 200, 'POST', '/payments/razorpay/verify', $signed($payment), $leena);
$check('one payment, not confirmed by itself', $payments($id) === '1' && $state($id) === 'paid_pending_confirmation/paid/none', $state($id));
$webhook('event id with another content', 409, 'payment.captured', ['amount' => 1] + $payment, "evt_{$run}_b", 'event_conflict');
$webhook('order of another shop is accepted and ignored', 200, 'payment.captured', ['order_id' => 'order_elsewhere', 'id' => 'pay_elsewhere'] + $payment, "evt_{$run}_e");
$wrong = $webhook('wrong amount is not recorded', 500, 'payment.captured', ['amount' => 100, 'id' => 'pay_cheap'] + $payment, "evt_{$run}_f", 'internal_error');
$check('  and the answer shows no internals', !preg_match('/amount|captured|\.php|SELECT/i', $wrong['detail']) && $payments($id) === '1');
$api('forged event', 401, 'POST', '/payments/razorpay/webhook', '{}', ['X-Razorpay-Signature: bad'], 'invalid_signature');
$check('payment is on the booking', $api('paid booking', 200, 'GET', '/bookings/' . $first, '', $leena)['data']['payments'][0]['method'] === 'online');
$api('paid booking cannot be paid again', 409, 'POST', '/payments/razorpay/order', ['bookingReference' => $first], $leena, 'not_payable');

$second = $all[0]['reference'];
$secondId = (int) $value("SELECT id FROM #__kaar_bookings WHERE reference = '{$second}'");
$act($secondId, 'quote', ['price' => $price, 'valid_hours' => 48]);
$sql("UPDATE #__kaar_quotes SET expires_at = NOW() - INTERVAL 1 DAY WHERE booking_id = {$secondId}");
$check('expired quote cannot be paid', $api('expired quote', 200, 'GET', "/bookings/{$second}/quote", '', $kabir)['data']['payable'] === false);
$api('  no order for it', 409, 'POST', '/payments/razorpay/order', ['bookingReference' => $second], $kabir, 'not_payable');
$act($secondId, 'quote', ['price' => $price, 'valid_hours' => 48]);
$payment = $pay($api('order for a new quote', 201, 'POST', '/payments/razorpay/order', ['bookingReference' => $second], $kabir)['data']['orderId']);
[$raw, $signature] = $event('payment.captured', $payment);
$row = "INSERT INTO #__kaar_webhook_events (provider, event_id, event_type, payload_hash, status, created, claimed_at) VALUES ('razorpay', 'evt_{$run}_g', 'payment.captured', '" . hash('sha256', $raw) . "', 'processing', NOW(), UTC_TIMESTAMP())";
$sql($row);
$webhook('event that is being handled', 409, 'payment.captured', $payment, "evt_{$run}_g", 'event_in_progress');
$sql("UPDATE #__kaar_webhook_events SET claimed_at = claimed_at - INTERVAL 10 MINUTE WHERE event_id = 'evt_{$run}_g'");
$webhook('event whose first run died', 200, 'payment.captured', $payment, "evt_{$run}_g");
$check('  is recorded', $payments($secondId) === '1' && $state($secondId) === 'paid_pending_confirmation/paid/none', $state($secondId));

if (count($together) > 1) {
    for ($round = 1; $round <= 4; $round++) {
        $raceRef = $all[$round]['reference'];
        $raceId = (int) $value("SELECT id FROM #__kaar_bookings WHERE reference = '{$raceRef}'");
        $act($raceId, 'quote', ['price' => $price, 'valid_hours' => 48]);
        $payment = $pay($api("order {$round}", 201, 'POST', '/payments/razorpay/order', ['bookingReference' => $raceRef], $kabir)['data']['orderId']);
        [$raw, $signature] = $event('payment.captured', $payment);
        $answers = $race('/payments/razorpay/webhook', $raw, [$signature, "X-Razorpay-Event-Id: evt_{$run}_race{$round}"]);
        $check("event twice at the same moment, round {$round}", in_array(200, array_column($answers, 0), true) && array_diff(array_column($answers, 0), [200, 409]) === [] && $payments($raceId) === '1' && $state($raceId) === 'paid_pending_confirmation/paid/none', $state($raceId) . print_r($answers, true));
    }
}

echo "Cancellation\n";
$rested();
$third = $api('booking to cancel', 201, 'POST', '/bookings', $request, $leena)['data']['reference'];
$thirdId = (int) $value("SELECT id FROM #__kaar_bookings WHERE reference = '{$third}'");
$check('unpaid is cancelled at once', $api('cancel', 200, 'POST', "/bookings/{$third}/cancel", ['reason' => 'Plans changed'], $leena)['data']['status'] === 'cancelled');
$history = $value("SELECT COUNT(*) FROM #__kaar_booking_history WHERE booking_id = {$thirdId}");
$check('  again gives the same answer', $api('cancel again', 200, 'POST', "/bookings/{$third}/cancel", '', $leena)['data']['status'] === 'cancelled' && $value("SELECT COUNT(*) FROM #__kaar_booking_history WHERE booking_id = {$thirdId}") === $history);
$check('paid becomes a request', $api('ask to cancel', 200, 'POST', "/bookings/{$second}/cancel", ['reason' => 'Ill'], $kabir)['data']['cancellationRequested'] === true && $state($secondId) === 'paid_pending_confirmation/paid/cancel_requested');
$check('  again gives the same answer', $api('ask again', 200, 'POST', "/bookings/{$second}/cancel", '', $kabir)['data']['cancellationRequested'] === true);

echo "Driver\n";

foreach (['driver-a' => 1, 'driver-b' => 2] as $name => $driverId) {
    $tokens[$name] = $as($signIn($name . '@example.test'));
    $sql("UPDATE #__kaar_drivers SET user_id = (SELECT id FROM #__users WHERE email = '{$name}@example.test') WHERE id = {$driverId}");
}

$api('customers are not drivers', 403, 'GET', '/driver/trips', '', $leena, 'driver_profile_required');
$check('trip can be assigned', str_contains($act($id, 'assign', ['vehicle_id' => 1, 'driver_id' => 1])->text(), 'confirmed and assigned'), $admin->text());
$assigned = $api('customer sees who comes', 200, 'GET', '/bookings/' . $first, '', $leena)['data'];
$check('  vehicle and driver', $assigned['vehicle']['registrationNumber'] === 'JK01AB1001' && $assigned['driver'] === ['name' => 'Bilal Ahmad', 'phone' => '9906000001'], print_r($assigned, true));
$mine = array_column($api('trips of driver A', 200, 'GET', '/driver/trips', '', $tokens['driver-a'])['data'], null, 'reference');
$check('  has the trip with the phone number', $mine[$first]['customerPhone'] === '9845000001' && $mine[$first]['action'] === 'none' && $mine[$first]['problem'] !== null, print_r($mine, true));
$check('  driver B does not', !in_array($first, array_column($api('trips of driver B', 200, 'GET', '/driver/trips', '', $tokens['driver-b'])['data'], 'reference'), true));
$go = static fn (string $name, int $status, string $action, string $driver, string $code = ''): array => $api($name, $status, 'POST', "/driver/trips/{$first}/{$action}", '', $tokens[$driver], $code);
$go('other driver cannot start it', 404, 'start', 'driver-b', 'not_found');
$go('two months early is too early', 409, 'start', 'driver-a', 'invalid_trip_state');
$sql("UPDATE #__kaar_bookings SET departure_at = UTC_TIMESTAMP() + INTERVAL 2 HOUR WHERE id = {$id}");
$go('not completed before it started', 409, 'complete', 'driver-a', 'invalid_trip_state');
$sql('UPDATE #__kaar_vehicles SET compliance_blocked = 1 WHERE id = 1');
$go('not with invalid papers', 409, 'start', 'driver-a', 'invalid_trip_state');
$sql('UPDATE #__kaar_vehicles SET compliance_blocked = 0 WHERE id = 1');
$check('start', $go('driver starts', 200, 'start', 'driver-a')['data']['action'] === 'complete');
$go('  again is safe', 200, 'start', 'driver-a');
$go('other driver cannot complete it', 404, 'complete', 'driver-b', 'not_found');
$done = $go('driver completes', 200, 'complete', 'driver-a')['data'];
$check('  the phone number is gone', $done['status'] === 'completed' && $done['customerPhone'] === null);
$go('  again is safe', 200, 'complete', 'driver-a');
$check('  history has each step once, by the driver', $value("SELECT GROUP_CONCAT(to_status, ':', u.email ORDER BY h.id) FROM #__kaar_booking_history h INNER JOIN #__users u ON u.id = h.actor_id WHERE booking_id = {$id} AND to_status IN ('in_progress', 'completed')") === 'in_progress:driver-a@example.test,completed:driver-a@example.test');
$api('completed trip cannot be cancelled', 409, 'POST', "/bookings/{$first}/cancel", '', $leena, 'not_cancellable');

echo "Limits\n";
$sql('DELETE FROM #__kaar_rate_limits');
$option('api_rate_limit_per_minute', 10);

// Start early in a minute, so the count does not begin again halfway.
(int) date('s') > 40 && sleep(61 - (int) date('s'));

for ($call = 1; $call <= 10; $call++) {
    $api("estimate {$call}", 200, 'POST', '/estimates', $trip);
}

$limited = $api('the eleventh has to wait', 429, 'POST', '/estimates', $trip, [], 'too_many_requests');
$wait = (int) $limited['headers']['retry-after'];
$check('  and is told how long', $wait >= 1 && $wait <= 60);
$api('signed-in customers have their own limit', 200, 'GET', '/bookings', '', $leena);
$api('browsing has more room', 200, 'GET', '/packages');
$webhook('payment events are never limited', 200, 'payment.captured', $payment, "evt_{$run}_z");
$option('api_rate_limit_per_minute', 600);

for ($call = 1; $call <= 10; $call++) {
    $api("guess {$call}", 401, 'POST', '/auth/verify', ['email' => 'leena@example.test', 'otp' => '111111'], [], 'invalid_code');
}

$api('codes for one address cannot be guessed on', 429, 'POST', '/auth/verify', ['email' => 'leena@example.test', 'otp' => '111111'], [], 'too_many_requests');

echo "End\n";
$api('sign out', 200, 'POST', '/auth/logout', '', $leena);
$api('  ends the session', 401, 'GET', '/bookings', '', $leena, 'authentication_required');
// phase4.php covers invoices.
$untested = array_diff($contract->untested(), ['GET /bookings/{reference}/invoice']);
$check('every described operation succeeded at least once', $untested === [], implode("\n", $untested));
$check('no message is stuck', $value("SELECT COUNT(*) FROM #__kaar_notifications WHERE status NOT IN ('sent', 'skipped')") === '0', print_r($sql("SELECT event_type, status, last_error FROM #__kaar_notifications WHERE status NOT IN ('sent', 'skipped')"), true));
$option('api_rate_limit_per_minute', 60);

echo "\nAll {$checks} checks passed. {$responses} responses match openapi.yaml.\n";
