<?php

declare(strict_types=1);

/**
 * Runs the phase 1 journeys against a real Joomla: website request with online payment, phone booking with UPI,
 * cancellation with a late payment, package link and mobile API.
 *
 * It WRITES to the site, so it needs KAAR_E2E=1, a loopback address and a site without bookings.
 * See TEST_PLAN.md for the setup.
 */

namespace KaarBooking\Tests\E2e;

require __DIR__ . '/Browser.php';

$env = static fn (string $name): string => (string) getenv($name) ?: exit("Set {$name}. See TEST_PLAN.md.\n");
$env('KAAR_E2E') === '1' || exit("Set KAAR_E2E=1 to confirm that this site is disposable.\n");
$site = rtrim($env('KAAR_E2E_URL'), '/');
$mail = rtrim($env('KAAR_E2E_MAILPIT'), '/');
$stub = rtrim($env('KAAR_RAZORPAY_API_BASE'), '/');

foreach ([$site, $mail, $stub] as $url) {
    parse_url($url, PHP_URL_HOST) === '127.0.0.1' || exit("Only 127.0.0.1 is allowed, not {$url}.\n");
}

require $env('KAAR_E2E_CONFIG');
$config = new \JConfig();
$db = new \mysqli($config->host, $config->user, $config->password, $config->db);
$sql = static fn (string $query): array => ($result = $db->query(str_replace('#__', $config->dbprefix, $query))) instanceof \mysqli_result ? $result->fetch_all(MYSQLI_ASSOC) : [];
$value = static fn (string $query): string => (string) (array_values($sql($query)[0] ?? [''])[0] ?? '');
$value('SELECT COUNT(*) FROM #__kaar_bookings') === '0' || exit("This site already has bookings. Use an empty one.\n");

$checks = 0;
$check = static function (string $name, bool $ok, string $detail = '') use (&$checks): void {
    $checks++;
    echo $ok ? "  ok   {$name}\n" : "  FAIL {$name}\n{$detail}\n";
    $ok || exit(1);
};
$see = static fn (string $name, Browser $page, string ...$texts) => array_map(
    static fn (string $text) => $check($name . ': "' . $text . '"', str_contains($page->text(), $text), '       HTTP ' . $page->status . ' ' . $page->url . "\n       " . mb_substr($page->text(), 0, 3000)),
    $texts
);
/** Newest message to an address whose subject contains the text. */
$message = static function (string $to, string $subject) use ($mail): ?array {
    $http = new Browser($mail);

    foreach ($http->get('/api/v1/messages?limit=200')->data()['messages'] ?? [] as $item) {
        if (in_array($to, array_column($item['To'], 'Address'), true) && str_contains($item['Subject'], $subject)) {
            return $http->get('/api/v1/message/' . $item['ID'])->data();
        }
    }

    return null;
};
$mailed = static function (string $to, string $subject, string ...$contains) use ($message, $check): string {
    $found = $message($to, $subject);
    $text = (string) ($found['Text'] ?? '');
    $check("email to {$to}: {$subject}", $found !== null);

    foreach ([...$contains] as $part) {
        $check("  mentions {$part}", str_contains($text, $part), $text);
    }

    $check('  has no unfilled text', !preg_match('/\{[A-Z_]+\}|COM_KAARBOOKING/', $found['Subject'] . $text), $text);

    return $text;
};
$link = static fn (string $text): string => preg_match('~http://\S+~', $text, $match) ? $match[0] : '';

// Settings that the options screen would save.
$params = json_decode($value("SELECT params FROM #__extensions WHERE element = 'com_kaarbooking'") ?: '{}', true) ?: [];
$params = array_merge($params, ['razorpay_key_id' => $env('KAAR_E2E_RAZORPAY_KEY_ID'), 'payment_provider' => 'razorpay', 'manual_payment_enabled' => 1, 'manual_payment_upi_id' => 'kaar@upi', 'manual_payment_instructions' => 'Any UPI app works.', 'operator_email' => 'office@example.test']);
$sql("UPDATE #__extensions SET params = '" . $db->real_escape_string(json_encode($params)) . "' WHERE element = 'com_kaarbooking'");
(new Browser($mail))->json('DELETE', '/api/v1/messages');

$admin = new Browser($site . '/administrator/index.php');
$admin->get('');
$admin->post('', ['username' => $env('KAAR_E2E_ADMIN_USER'), 'passwd' => $env('KAAR_E2E_ADMIN_PASSWORD'), 'option' => 'com_login', 'task' => 'login', $admin->token() => 1]);
$check('administrator signs in', !str_contains($admin->body, 'name="passwd"'));
$view = static fn (string $name): Browser => $admin->get('?option=com_kaarbooking&view=' . $name);
$save = static function (string $record, array $fields, int $id = 0) use ($admin, $view): Browser {
    $admin->get('?option=com_kaarbooking&task=' . ($id ? $record . '.edit&id=' . $id : $record . '.add'));

    return $admin->post('?option=com_kaarbooking&layout=edit&id=' . $id, ['jform' => ['id' => $id] + $fields, 'task' => $record . '.save', $admin->token() => 1]);
};
$act = static function (int $id, string $task, array $fields = []) use ($admin, $sql): Browser {
    $admin->get('?option=com_kaarbooking&view=booking&id=' . $id);
    preg_match('/name="version" value="(\d+)"/', $admin->body, $version);

    return $admin->post('?option=com_kaarbooking&task=booking.' . $task, $fields + ['id' => $id, 'version' => $version[1] ?? 0, $admin->token() => 1]);
};

echo "Screens open on an empty site\n";

foreach (['dashboard', 'bookings', 'vehicles', 'drivers', 'companies', 'packages', 'vehicletypes', 'priceplans', 'inspections', 'kyc', 'customers', 'livetrips', 'onboarding'] as $name) {
    $page = $view($name);
    $check($name, $page->status === 200 && !preg_match('/COM_KAARBOOKING_\w+/', $page->text(), $raw) && !str_contains($page->body, 'Warning</b>') && !str_contains($page->body, 'Deprecated</b>'), 'HTTP ' . $page->status . ' ' . ($raw[0] ?? '') . ' ' . mb_substr($page->text(), 0, 800));
}

echo "Fleet setup\n";
$see('vehicle type', $save('vehicletype', ['title' => 'Innova Crysta', 'passenger_capacity' => 7, 'luggage_capacity' => 4, 'with_driver' => 1, 'self_drive' => 0, 'state' => 1, 'ordering' => 1]), 'Innova Crysta');
$typeId = (int) $value('SELECT id FROM #__kaar_vehicle_types');
$see('price plan', $save('priceplan', ['title' => 'Innova outstation', 'vehicle_type_id' => $typeId, 'service_type' => '', 'per_km' => 20, 'min_km_per_day' => 250, 'driver_allowance' => 500, 'tax_percent' => 5, 'base_fare' => 0, 'state' => 1]), 'Innova outstation');
$see('company', $save('company', ['name' => 'Valley Tours', 'organisation_type' => 'touring_company', 'address' => 'Srinagar', 'status' => 'active']), 'Valley Tours');
$see('package', $save('package', ['title' => 'Gulmarg weekend', 'summary' => 'Two days', 'duration_days' => 2, 'duration_nights' => 1, 'booking_mode' => 'per_seat', 'vehicle_type_id' => $typeId, 'capacity' => 7, 'base_price' => 4500, 'inclusions' => "Hotel\nBreakfast", 'state' => 1]), 'Gulmarg weekend');

foreach (['JK01AB1001', 'JK01AB1002'] as $plate) {
    $see('vehicle', $save('vehicle', ['registration_number' => $plate, 'vehicle_type_id' => $typeId, 'make' => 'Toyota', 'model' => 'Innova', 'model_year' => 2024, 'condition_status' => 'good', 'operational_status' => 'active', 'state' => 1]), $plate);
}

$see('duplicate plate is refused', $save('vehicle', ['registration_number' => 'jk01ab1001', 'vehicle_type_id' => $typeId, 'condition_status' => 'good', 'operational_status' => 'active', 'state' => 1]), 'already has this registration number');

foreach ([['Bilal Ahmad', '9906000001', 'bilal', 'JK0120110012345'], ['Tariq Lone', '9906000002', 'tariq', 'JK0120110054321']] as [$name, $phone, $mailbox, $licence]) {
    $see('driver', $save('driver', ['display_name' => $name, 'phone' => $phone, 'email' => $mailbox . '@example.test', 'licence_number' => $licence, 'date_of_birth' => '1985-04-02']), $name);
}

$check('full licence number is not stored', $value("SELECT COUNT(*) FROM #__kaar_drivers WHERE licence_number_masked LIKE '%0012345%'") === '0');
$driver = static function (string $task, int $id) use ($admin, $view): Browser {
    $view('drivers');

    return $admin->post('?option=com_kaarbooking&task=drivers.' . $task, ['id' => $id, $admin->token() => 1]);
};
$see('driver without papers cannot be activated', $driver('activate', 1), 'Verify all required driver documents');
$pdf = tempnam(sys_get_temp_dir(), 'kaar');
file_put_contents($pdf, "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF\n");

foreach ($sql('SELECT code, subject_type, expiry_required FROM #__kaar_document_types WHERE required_for_compliance = 1 AND subject_type <> "customer"') as $type) {
    foreach ([1, 2] as $subject) {
        $view('kyc');
        $admin->upload('?option=com_kaarbooking&task=kyc.upload', ['subject_type' => $type['subject_type'], 'subject_id' => $subject, 'document_type' => $type['code'], 'issue_date' => '2024-01-01', 'expiry_date' => $type['expiry_required'] ? date('Y-m-d', time() + 400 * 86400) : '', 'proof' => new \CURLFile($pdf, 'application/pdf', 'proof.pdf'), $admin->token() => 1]);
        $admin->post('?option=com_kaarbooking&task=kyc.decide', ['id' => $value('SELECT MAX(id) FROM #__kaar_documents'), 'decision' => 'verified', 'reason' => 'Checked', $admin->token() => 1]);
    }
}

unlink($pdf);
$check('papers verified', $value("SELECT COUNT(*) FROM #__kaar_drivers WHERE compliance_status = 'verified'") . $value("SELECT COUNT(*) FROM #__kaar_vehicles WHERE compliance_status = 'verified'") === '22', $admin->text());
$see('driver 1', $driver('activate', 1), 'can now be assigned');
$see('driver 2', $driver('activate', 2), 'can now be assigned');
$inspect = static function (int $vehicle, string $result) use ($admin, $view): Browser {
    $view('inspections');

    return $admin->post('?option=com_kaarbooking&task=vehicles.inspect', ['vehicle_id' => $vehicle, 'result' => $result, 'inspection_date' => date('Y-m-d'), 'check_identity' => 1, $admin->token() => 1]);
};
$see('failed inspection', $inspect(2, 'failed'), 'inspection was recorded');
$check('failed inspection blocks the vehicle and leaves its papers alone', $value("SELECT CONCAT(operational_status, '/', compliance_status) FROM #__kaar_vehicles WHERE id = 2") === 'blocked/verified');
$see('blocked vehicle cannot be edited back to active', $save('vehicle', ['registration_number' => 'JK01AB1002', 'vehicle_type_id' => $typeId, 'condition_status' => 'good', 'operational_status' => 'active', 'state' => 1], 2), 'Record a passed inspection');

foreach (['vehicle', 'driver', 'company', 'package', 'vehicletype', 'priceplan'] as $record) {
    $page = $admin->get('?option=com_kaarbooking&task=' . $record . '.edit&id=1');
    $check($record . ' opens for editing', $page->status === 200 && str_contains($page->body, 'name="jform['), $page->text());
}

$check('a missing record gives 404', $admin->get('?option=com_kaarbooking&task=vehicle.edit&id=999')->status === 404);

echo "Website request, online payment, reassignment, completion\n";
$zone = new \DateTimeZone($config->offset);
$depart = (new \DateTimeImmutable('+20 days', $zone))->setTime(9, 0);
$return = $depart->modify('+1 day')->setTime(18, 0);
$request = static function (Browser $visitor, array $fields, string $query = '') use ($depart, $return, $typeId): Browser {
    $visitor->get('/index.php?option=com_kaarbooking&view=booking' . $query);

    return $visitor->post('/index.php?option=com_kaarbooking&task=booking.submit', $fields + [
        'service_type' => 'outstation_round_trip', 'origin_text' => 'Srinagar airport', 'destination_text' => 'Pahalgam', 'departure_at' => $depart->format('Y-m-d\TH:i'),
        'return_at' => $return->format('Y-m-d\TH:i'), 'passengers' => 4, 'vehicle_type_id' => $typeId, 'driver_mode' => 'with_driver',
        'customer_name' => 'Asha Rao', 'customer_phone' => '+91 98450 12345', 'customer_email' => 'asha@example.test', $visitor->token() => 1,
    ]);
};
$asha = new Browser($site);
$see('missing return time is explained', $request($asha, ['return_at' => '']), 'Enter the return date and time.');
$check('typed values are kept', str_contains($asha->body, 'value="Pahalgam"'));
$see('request', $request($asha, []), 'We received your request', $depart->format('g:i a'));
$id = (int) $value('SELECT MAX(id) FROM #__kaar_bookings');
$reference = $value('SELECT reference FROM #__kaar_bookings WHERE id = ' . $id);
$utc = $depart->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s');
$check('departure is stored in UTC', $value('SELECT departure_at FROM #__kaar_bookings WHERE id = ' . $id) === $utc);
$mailed('asha@example.test', 'We received your booking request', $reference, 'Pahalgam', $depart->format('g:i a'));
$operatorText = $mailed('office@example.test', 'New booking request', 'Asha Rao');
$check('office email carries no customer link', $link($operatorText) === '');

$page = $view('booking&id=' . $id);
$see('booking screen', $page, 'Set price', 'Asha Rao');
$check('price form is filled from the price plan', (bool) preg_match('/name="price\[perKm\]"[^>]*value="20"/', $page->body) && (bool) preg_match('/name="price\[days\]"[^>]*value="2"/', $page->body));
$price = ['distanceKm' => 200, 'perKm' => 20, 'minKmPerDay' => 250, 'days' => 2, 'driverAllowance' => 500, 'baseFare' => 0, 'tolls' => 0, 'discount' => 0, 'taxPercent' => 5];
$see('quote', $act($id, 'quote', ['price' => $price, 'valid_hours' => 48]), 'waiting for payment', '₹11,550.00');
$tripLink = $link($mailed('asha@example.test', 'Your price for', '₹11,550.00', 'held until'));
$stranger = new Browser($site);
$see('payment link opens without an account', $stranger->get($tripLink), 'Pay ₹11,550.00', 'kaar@upi', 'Driver allowance');
$check('payment page is private', str_contains($stranger->headers['cache-control'] ?? '', 'no-store') && str_contains($stranger->body, 'noindex'));
$check('changed link is refused', (new Browser($site))->get(preg_replace('/([?&]s=)./', '${1}0', $tripLink) === $tripLink ? $tripLink . '0' : preg_replace('/([?&]s=)./', '${1}0', $tripLink))->status === 404);

parse_str((string) parse_url(html_entity_decode($tripLink), PHP_URL_QUERY), $query);
$access = array_intersect_key($query, array_flip(['ref', 'e', 's']));
$pay = static function (Browser $visitor, string $tripLink, array $access) use ($stub): array {
    $visitor->get($tripLink);
    $visitor->post('/index.php?option=com_kaarbooking&task=trip.pay', $access + [$visitor->token() => 1]);
    preg_match('/"orderId":"(order_\w+)"/', $visitor->body, $order);

    return $order ? (new Browser($stub))->json('POST', '/test/pay', ['order_id' => $order[1]])->data() : throw new \RuntimeException('Checkout did not open: ' . $visitor->text());
};
$secret = $env('KAAR_RAZORPAY_KEY_SECRET');
$verify = static fn (Browser $visitor, array $access, array $payment, string $signature): Browser => $visitor->post('/index.php?option=com_kaarbooking&task=trip.verify', $access + [
    'razorpay_order_id' => $payment['order_id'], 'razorpay_payment_id' => $payment['id'], 'razorpay_signature' => $signature, $visitor->token() => 1,
]);
$payment = $pay($stranger, $tripLink, $access);
$check('order has the quoted amount', $payment['amount'] === 1155000);
$see('forged payment is refused', $verify($stranger, $access, $payment, str_repeat('0', 64)), 'could not be verified', 'Pay ₹11,550.00');
$see('payment', $verify($stranger, $access, $payment, hash_hmac('sha256', $payment['order_id'] . '|' . $payment['id'], $secret)), 'We received your payment');
$check('payment does not confirm the booking', $value('SELECT status FROM #__kaar_bookings WHERE id = ' . $id) === 'paid_pending_confirmation');
$mailed('asha@example.test', 'We received your payment', '₹11,550.00');
$mailed('office@example.test', 'Paid: ' . $reference);

$webhook = static function (array $payment, string $event, ?string $signature = null) use ($site, $env): Browser {
    $raw = json_encode(['event' => 'payment.captured', 'payload' => ['payment' => ['entity' => $payment]]]);

    return (new Browser($site))->json('POST', '/api/index.php/v1/kaar/payments/razorpay/webhook', $raw, ['X-Razorpay-Signature: ' . ($signature ?? hash_hmac('sha256', $raw, $env('KAAR_RAZORPAY_WEBHOOK_SECRET'))), 'X-Razorpay-Event-Id: ' . $event]);
};
$check('forged webhook gets 401', $webhook($payment, 'evt_forged', 'bad')->status === 401);
$check('webhook after the browser is accepted', $webhook($payment, 'evt_1')->status === 200);
$check('repeated webhook is recognised', ($webhook($payment, 'evt_1')->data()['duplicate'] ?? false) === true);
$check('payment is recorded once', $value('SELECT COUNT(*) FROM #__kaar_payments WHERE booking_id = ' . $id) === '1' && $value('SELECT COALESCE(attention_code, "none") FROM #__kaar_bookings WHERE id = ' . $id) === 'none');

$see('blocked vehicle cannot be assigned', $act($id, 'assign', ['vehicle_id' => 2, 'driver_id' => 1]), 'Confirm and assign');
$check('  booking is unchanged', $value('SELECT status FROM #__kaar_bookings WHERE id = ' . $id) === 'paid_pending_confirmation');
$see('confirm and assign', $act($id, 'assign', ['vehicle_id' => 1, 'driver_id' => 1]), 'confirmed and assigned', 'Ready to go');
$mailed('asha@example.test', 'Your trip is confirmed', 'JK01AB1001', 'Bilal Ahmad', '9906000001');
$mailed('bilal@example.test', 'New trip on', 'Asha Rao', '98450 12345');
$inspect(2, 'passed');
$see('reassign', $act($id, 'reassign', ['vehicle_id' => 2, 'driver_id' => 2, 'reason' => 'Breakdown']), 'was changed', 'JK01AB1002');
$mailed('asha@example.test', 'New vehicle or driver', 'JK01AB1002', 'Tariq Lone');
$mailed('bilal@example.test', 'no longer yours');
$mailed('tariq@example.test', 'New trip on');
$see('customer page shows the new vehicle', $stranger->get($tripLink), 'JK01AB1002', 'Tariq Lone');
$admin->get('?option=com_kaarbooking&view=booking&id=' . $id);
$see('outdated screen cannot overwrite a newer change', $admin->post('?option=com_kaarbooking&task=booking.changeStatus', ['id' => $id, 'version' => 1, 'status' => 'in_progress', $admin->token() => 1]), 'Someone else changed this booking');

echo "Phone booking paid by UPI\n";
$view('bookings');
$admin->post('?option=com_kaarbooking&task=booking.createPhone', [
    'product_type' => 'vehicle', 'customer_name' => 'Ravi Menon', 'customer_phone' => '9847012345', 'customer_email' => 'ravi@example.test', 'service_type' => 'outstation_one_way', 'vehicle_type_id' => $typeId,
    'origin_text' => 'Srinagar', 'destination_text' => 'Sonamarg', 'departure_at' => $depart->modify('+2 hours')->format('Y-m-d\TH:i'), 'passengers' => 2, 'driver_mode' => 'with_driver', 'admin_notes' => 'Called at noon', $admin->token() => 1,
]);
$see('phone booking opens for pricing', $admin, 'Set price', 'Ravi Menon', 'Called at noon');
$phoneId = (int) $value('SELECT MAX(id) FROM #__kaar_bookings');
$act($phoneId, 'quote', ['price' => ['baseFare' => 6000, 'days' => 1, 'taxPercent' => 5], 'valid_hours' => 24]);
$mailed('ravi@example.test', 'Your price for', '₹6,300.00');
$see('UPI payment', $act($phoneId, 'recordPayment', ['payment_reference' => 'UPI-4242']), 'payment was recorded');
$mailed('ravi@example.test', 'We received your payment');
$see('vehicle already on a trip is refused', $act($phoneId, 'assign', ['vehicle_id' => 2, 'driver_id' => 1]), 'Confirm and assign');
$check('  no double booking', $value('SELECT COUNT(*) FROM #__kaar_booking_resources WHERE booking_id = ' . $phoneId) === '0');
$see('assign', $act($phoneId, 'assign', ['vehicle_id' => 1, 'driver_id' => 1]), 'confirmed and assigned');
$mailed('ravi@example.test', 'Your trip is confirmed', 'JK01AB1001');

foreach ([$id, $phoneId] as $trip) {
    $see('start', $act($trip, 'changeStatus', ['status' => 'in_progress']), 'Trip in progress');
    $see('complete', $act($trip, 'changeStatus', ['status' => 'completed']), 'Completed');
}

echo "Package link, cancellation and late payment\n";
$packageId = (int) $value('SELECT id FROM #__kaar_packages');
$guest = new Browser($site);
$see('package page', $guest->get('/index.php?option=com_kaarbooking&view=packages'), 'Gulmarg weekend');
$see('package booking form', $guest->get('/index.php?option=com_kaarbooking&view=booking&package_id=' . $packageId), 'Gulmarg weekend', '₹4,500.00');
$see('package request', $request($guest, ['package_id' => $packageId, 'service_type' => 'tour_package', 'customer_name' => 'Meera Shah', 'customer_email' => 'meera@example.test'], '&package_id=' . $packageId), 'We received your request');
$packageBooking = (int) $value('SELECT MAX(id) FROM #__kaar_bookings');
$page = $view('booking&id=' . $packageBooking);
$check('per-seat price is filled in for four people', (bool) preg_match('/name="price\[baseFare\]"[^>]*value="18000"/', $page->body));
$act($packageBooking, 'quote', ['price' => ['baseFare' => 18000, 'days' => 1], 'valid_hours' => 48]);
$meeraLink = $link($mailed('meera@example.test', 'Your price for'));
parse_str((string) parse_url($meeraLink, PHP_URL_QUERY), $query);
$late = $pay($guest, $meeraLink, array_intersect_key($query, array_flip(['ref', 'e', 's'])));
$see('cancel', $act($packageBooking, 'changeStatus', ['status' => 'cancelled', 'reason' => 'Road closed']), 'Cancelled');
$mailed('meera@example.test', 'is cancelled');
$check('late webhook is accepted', $webhook($late, 'evt_late')->status === 200);
$check('booking stays cancelled and is flagged', $value("SELECT CONCAT(status, '/', attention_code, '/', payment_status) FROM #__kaar_bookings WHERE id = {$packageBooking}") === 'cancelled/payment_after_close/paid');
$mailed('office@example.test', 'Check the payment for', 'after this booking was closed');
$act($packageBooking, 'resolveAttention', ['note' => 'Refunded in Razorpay']);
$check('warning can be closed with a note', $value("SELECT COALESCE(attention_code, 'none') FROM #__kaar_bookings WHERE id = {$packageBooking}") === 'none');

echo "Package cart\n";
$cart = new Browser($site);
$cart->get('/index.php?option=com_kaarbooking&view=packages');
$see('cart', $cart->post('/index.php?option=com_kaarbooking&task=cart.add', ['package_id' => $packageId, 'quantity' => 2, $cart->token() => 1]), 'Gulmarg weekend');
$cart->get('/index.php?option=com_kaarbooking&view=checkout');
$see('checkout leads to payment', $cart->post('/index.php?option=com_kaarbooking&task=checkout.place', [
    'customer_name' => 'Omar Dar', 'customer_email' => 'omar@example.test', 'customer_phone' => '9900112233', 'date_of_birth' => '1988-01-01', 'accept_terms' => 1,
    'billing_address' => '1 Road', 'billing_city' => 'Srinagar', 'billing_state' => 'JK', 'billing_postal_code' => '190001', 'pickup_point' => 'Hotel',
    'passenger_details' => "Omar Dar | 1988-01-01\nSara Dar | 1990-01-01", 'departure_at' => $depart->format('Y-m-d\TH:i'), $cart->token() => 1,
]), 'Your price is ready', 'Pay ₹9,000.00');
$check('cart departure is stored in UTC', $value('SELECT departure_at FROM #__kaar_bookings ORDER BY id DESC LIMIT 1') === $utc);
$mailed('omar@example.test', 'Your price for', '₹9,000.00');

echo "Mobile API\n";
$api = static fn (string $method, string $path, array|string $data = '', array $headers = []): Browser => (new Browser($site . '/api/index.php/v1'))->json($method, $path, $data, $headers);
$system = $api('GET', '/kaar/system');
$check('system answers with its headers', $system->status === 200 && ($system->headers['x-kaar-api-version'] ?? '') === 'v1' && ($system->headers['x-content-type-options'] ?? '') === 'nosniff' && str_starts_with($system->headers['content-type'] ?? '', 'application/json'), print_r($system->headers, true) . $system->body);
$signIn = static function (string $email, array $extra = []) use ($api, $message): Browser {
    $api('POST', '/kaar/auth/challenge', ['email' => $email]);
    preg_match('/\b\d{6}\b/', (string) ($message($email, 'verification code')['Text'] ?? ''), $code);

    return $api('POST', '/kaar/auth/verify', ['email' => $email, 'otp' => $code[0] ?? '', 'deviceName' => 'Test'] + $extra);
};
$check('no token gets 401', $api('POST', '/kaar/bookings', [])->status === 401);
$session = $signIn('nadia@example.test', ['dateOfBirth' => '1990-01-01']);
$check('customer signs in with an emailed code', $session->status === 200, $session->body);
$auth = ['Authorization: Bearer ' . $session->data()['data']['accessToken']];
$check('administrator cannot sign in with an emailed code', $signIn($value('SELECT email FROM #__users ORDER BY id LIMIT 1'))->status === 401);
$core = $api('GET', '/users', '', ['Accept: application/vnd.api+json', ...$auth]);
$check('customer token opens no other Joomla route', in_array($core->status, [401, 403], true), $core->status . ' ' . $core->body);
$check('invalid JSON gets 400', $api('POST', '/kaar/bookings', '{bad', $auth)->status === 400);
$invalid = $api('POST', '/kaar/bookings', ['serviceType' => 'full_day'], $auth);
$check('missing departure gets 422 with the field name', $invalid->status === 422 && isset($invalid->data()['errors']['departureAt']), $invalid->body);
$created = $api('POST', '/kaar/bookings', ['serviceType' => 'outstation_round_trip', 'origin' => 'Srinagar', 'destination' => 'Leh', 'departureAt' => $depart->format(DATE_ATOM), 'returnAt' => $return->format(DATE_ATOM), 'passengers' => 2, 'vehicleTypeId' => $typeId], $auth);
$check('booking is created', $created->status === 201, $created->body);
$own = $api('GET', '/kaar/bookings/' . $created->data()['data']['reference'], '', $auth);
$check('own booking is visible with UTC times', $own->status === 200 && $own->data()['data']['departure_at'] === $utc && !isset($own->data()['data']['access_nonce']), $own->body);
$check('other bookings are not visible', $api('GET', '/kaar/bookings/' . $reference, '', $auth)->status === 404);
$check('unpriced booking cannot be paid', $api('POST', '/kaar/payments/razorpay/order', ['bookingReference' => $created->data()['data']['reference']], $auth)->status === 409);
$apiId = (int) $value('SELECT MAX(id) FROM #__kaar_bookings');
$act($apiId, 'quote', ['price' => ['baseFare' => 9000], 'valid_hours' => 48]);
$order = $api('POST', '/kaar/payments/razorpay/order', ['bookingReference' => $created->data()['data']['reference']], $auth);
$check('app gets a payment order', $order->status === 201 && $order->data()['data']['amount'] === 900000, $order->body);
$again = $api('POST', '/kaar/payments/razorpay/order', ['bookingReference' => $created->data()['data']['reference']], $auth);
$check('asking twice reuses the order', $again->data()['data']['orderId'] === $order->data()['data']['orderId']);
$paid = (new Browser($stub))->json('POST', '/test/pay', ['order_id' => $order->data()['data']['orderId']])->data();
$check('webhook before the app is accepted', $webhook($paid, 'evt_api')->status === 200);
$done = $api('POST', '/kaar/payments/razorpay/verify', ['razorpay_order_id' => $paid['order_id'], 'razorpay_payment_id' => $paid['id'], 'razorpay_signature' => hash_hmac('sha256', $paid['order_id'] . '|' . $paid['id'], $secret)], $auth);
$check('app verification after the webhook succeeds', $done->status === 200 && $done->data()['data']['bookingStatus'] === 'paid_pending_confirmation', $done->body);
$check('sign out ends the session', $api('POST', '/kaar/auth/logout', '', $auth)->status === 200 && $api('GET', '/kaar/bookings/' . $reference, '', $auth)->status === 401);
$check('no message is stuck', $value("SELECT COUNT(*) FROM #__kaar_notifications WHERE status NOT IN ('sent', 'skipped')") === '0', print_r($sql("SELECT event_type, status, last_error FROM #__kaar_notifications WHERE status NOT IN ('sent', 'skipped')"), true));

echo "\nAll {$checks} checks passed.\n";
