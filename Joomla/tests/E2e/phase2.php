<?php

declare(strict_types=1);

/**
 * Runs the phase 2 journeys on the site that phase1.php has filled: estimates, My bookings, receipt, cancellation,
 * bookings desk, calendar, limited permissions and the number of queries behind a long list.
 */

namespace KaarBooking\Tests\E2e;

require __DIR__ . '/common.php';

$typeId = (int) $value('SELECT id FROM #__kaar_vehicle_types ORDER BY id LIMIT 1');
$packageId = (int) $value('SELECT id FROM #__kaar_packages ORDER BY id LIMIT 1');
$typeId && $packageId || exit("Run phase1.php first.\n");
$component = '/index.php?option=com_kaarbooking';
$zone = new \DateTimeZone($config->offset);
$depart = (new \DateTimeImmutable('+40 days', $zone))->setTime(9, 0);
$return = $depart->modify('+1 day')->setTime(18, 0);

echo "Estimates\n";
$estimate = static fn (array $fields): array => (new Browser($site))->get($component . '&task=booking.estimate&format=json&' . http_build_query($fields))->data()['data'] ?? [];
$trip = ['service_type' => 'outstation_round_trip', 'departure_at' => $depart->format('Y-m-d\TH:i'), 'return_at' => $return->format('Y-m-d\TH:i'), 'passengers' => 4, 'driver_mode' => 'with_driver'];
$offer = $estimate($trip)['vehicles'][0] ?? [];
$check('two days follow the price plan with tax', ($offer['price'] ?? '') === 'From ₹11,550.00' && $offer['note'] === '2 days, up to 500 km. Then ₹21.00 per km.' && $offer['blocked'] === '', print_r($offer, true));
$check('one way counts one day', ($estimate(['service_type' => 'outstation_one_way'] + $trip)['vehicles'][0]['price'] ?? '') === 'From ₹5,775.00');
$check('a vehicle that is too small says so', ($estimate(['passengers' => 8] + $trip)['vehicles'][0]['blocked'] ?? '') === 'Too small. It seats 7.');
$check('a vehicle without self-drive says so', str_contains($estimate(['driver_mode' => 'self_drive'] + $trip)['vehicles'][0]['blocked'] ?? '', 'Not available'));
$check('unfinished dates do not break it', ($estimate(['departure_at' => 'x', 'return_at' => ''] + $trip)['vehicles'][0]['price'] ?? '') === 'From ₹5,775.00');
$check('package price counts people', ($estimate(['package_id' => $packageId, 'passengers' => 3])['package'] ?? '') === '₹13,500.00 for 3 people, with tax');

$visitor = new Browser($site);
$see('booking page shows prices before any script runs', $visitor->get($component . '&view=booking&service=outstation_round_trip&origin=Srinagar&destination=Leh&passengers=4&departure=' . $trip['departure_at'] . '&return_date=' . $trip['return_at'] . '&vehicle_type_id=' . $typeId), 'From ₹11,550.00', 'Up to 7 passengers, 4 bags');
$check('link fills the form', str_contains($visitor->body, 'value="Srinagar"') && str_contains($visitor->body, 'value="' . $trip['departure_at'] . '"') && (bool) preg_match('/name="vehicle_type_id" value="' . $typeId . '" checked/', $visitor->body));
$see('packages page', $visitor->get($component . '&view=packages'), '2 days, 1 night', '₹4,500.00 per person', 'Hotel');
$check('package link opens the booking page', (bool) preg_match('/href="[^"]*(view=booking|booking)[^"]*package_id=' . $packageId . '"/', $visitor->body));

echo "My bookings\n";
$account = static function (string $name) use ($sql, $value, $db, $site, $component): Browser {
    $email = $name . '@example.test';
    $sql("DELETE FROM #__users WHERE username = '{$email}'");
    $sql("INSERT INTO #__users (name, username, email, password, registerDate, params) VALUES ('" . ucfirst($name) . "', '{$email}', '{$email}', '" . $db->real_escape_string(password_hash('Customer-Pass-1', PASSWORD_BCRYPT, ['cost' => 4])) . "', NOW(), '{}')");
    $id = $value("SELECT id FROM #__users WHERE username = '{$email}'");
    $sql("INSERT INTO #__user_usergroup_map (user_id, group_id) VALUES ({$id}, 2)");
    $browser = new Browser($site);
    $browser->get($component . '&view=mybookings');

    return $browser;
};
$signIn = static function (Browser $browser, string $name) use ($component): Browser {
    preg_match('/name="return" value="([^"]+)"/', $browser->body, $return);

    return $browser->post('/index.php?option=com_users&task=user.login', ['username' => $name . '@example.test', 'password' => 'Customer-Pass-1', 'return' => $return[1] ?? '', $browser->token() => 1]);
};
$asha = $account('asha2');
$see('a visitor is asked to sign in', $asha, 'Sign in to see your bookings.');
$see('signing in leads back to an empty list', $signIn($asha, 'asha2'), 'You have no bookings yet.');
$imran = $account('imran');
$signIn($imran, 'imran');
$book = static function (Browser $browser, array $fields = []) use ($component, $trip, $typeId, $value): int {
    $browser->get($component . '&view=booking');
    $browser->post($component . '&task=booking.submit', $fields + $trip + ['origin_text' => 'Srinagar', 'destination_text' => 'Leh', 'vehicle_type_id' => $typeId, 'customer_name' => 'Asha Two', 'customer_phone' => '9845000000', 'customer_email' => 'asha2@example.test', $browser->token() => 1]);

    return (int) $value('SELECT MAX(id) FROM #__kaar_bookings');
};
$before = (int) $value('SELECT MAX(id) FROM #__kaar_bookings');
$check('a refused request creates nothing', $book($asha, ['return_at' => '']) === $before);
$check('  and marks the field', (bool) preg_match('/name="return_at"[^>]*aria-invalid="true" aria-describedby="kaar-problem"/', $asha->body) && str_contains($asha->body, 'id="kaar-problem">Enter the return date and time.'), mb_substr($asha->body, (int) strpos($asha->body, 'return_at'), 600));
$first = $book($asha);
$check('the request belongs to the account', $first > $before && $value("SELECT created_by FROM #__kaar_bookings WHERE id = {$first}") === $value("SELECT id FROM #__users WHERE username = 'asha2@example.test'"), $asha->text());
$reference = $value("SELECT reference FROM #__kaar_bookings WHERE id = {$first}");
$see('it is in My bookings', $asha->get($component . '&view=mybookings'), 'Srinagar to Leh', 'Request received', 'See details');
$check('nobody else sees it', !str_contains($imran->get($component . '&view=mybookings')->text(), 'Leh') && $imran->get($component . '&view=trip&ref=' . $reference)->status === 404);
$see('the owner opens it without a signed link', $asha->get($component . '&view=trip&ref=' . $reference), 'We received your request', 'Cancel booking');
$imran->get($component . '&view=booking');
$check('another customer cannot cancel it', $imran->post($component . '&task=trip.cancel', ['ref' => $reference, $imran->token() => 1])->status === 404 && $value("SELECT status FROM #__kaar_bookings WHERE id = {$first}") === 'pending_admin_review');
$tripLink = $link($mailed('asha2@example.test', 'We received your booking request', $reference));
$guest = new Browser($site);
$check('someone with only the link cannot cancel', !str_contains($guest->get($tripLink)->text(), 'Cancel booking') && $guest->post($component . '&task=trip.cancel', ['ref' => $reference, $guest->token() => 1])->status === 404);
$asha->get($component . '&view=trip&ref=' . $reference);
$see('the owner cancels an unpaid booking', $asha->post($component . '&task=trip.cancel', ['ref' => $reference, 'reason' => 'Plans changed', $asha->token() => 1]), 'Your booking is cancelled.', 'This booking is cancelled');
$check('  it is cancelled at once', $value("SELECT CONCAT(status, '/', COALESCE(attention_code, 'none')) FROM #__kaar_bookings WHERE id = {$first}") === 'cancelled/none');
$mailed('office@example.test', 'Customer cancelled ' . $reference, 'Asha Two');
$mailed('asha2@example.test', 'is cancelled', $reference);

$second = $book($asha);
$reference = $value("SELECT reference FROM #__kaar_bookings WHERE id = {$second}");
$act($second, 'quote', ['price' => ['distanceKm' => 200, 'perKm' => 20, 'minKmPerDay' => 250, 'days' => 2, 'driverAllowance' => 500, 'baseFare' => 0, 'tolls' => 0, 'discount' => 0, 'taxPercent' => 5], 'valid_hours' => 48]);
$see('My bookings asks for payment', $asha->get($component . '&view=mybookings'), 'Waiting for your payment', '₹11,550.00', 'See and pay');
$asha->get($component . '&view=trip&ref=' . $reference);
preg_match_all('/name="(ref|e|s)" value="([^"]+)"/', $asha->body, $access);
$asha->post($component . '&task=trip.pay', array_combine($access[1], $access[2]) + [$asha->token() => 1]);
preg_match('/"orderId":"(order_\w+)"/', $asha->body, $order);
$payment = (new Browser($stub))->json('POST', '/test/pay', ['order_id' => $order[1] ?? ''])->data();
$see('the owner pays from My bookings and gets a receipt', $asha->post($component . '&task=trip.verify', array_combine($access[1], $access[2]) + [
    'razorpay_order_id' => $payment['order_id'], 'razorpay_payment_id' => $payment['id'], 'razorpay_signature' => hash_hmac('sha256', $payment['order_id'] . '|' . $payment['id'], $env('KAAR_RAZORPAY_KEY_SECRET')), $asha->token() => 1,
]), 'We received your payment', 'Receipt', 'Online payment', $payment['id'], 'Ask to cancel');
$asha->get($component . '&view=trip&ref=' . $reference);
$token = $asha->token();
$see('a paid booking is cancelled by request', $asha->post($component . '&task=trip.cancel', ['ref' => $reference, $token => 1]), 'We received your request to cancel', 'You asked to cancel this booking.');
$check('  the booking itself is unchanged', $value("SELECT CONCAT(status, '/', attention_code) FROM #__kaar_bookings WHERE id = {$second}") === 'paid_pending_confirmation/cancel_requested');
$see('  asking twice is refused', $asha->post($component . '&task=trip.cancel', ['ref' => $reference, $token => 1]), 'can no longer be cancelled here');
$mailed('office@example.test', 'Customer wants to cancel ' . $reference, 'stays booked until');
$see('  the office sees it in the queue', $view('bookings&queue=action'), 'Wants to cancel', 'Fix problem');
$act($second, 'changeStatus', ['status' => 'cancelled', 'reason' => 'Customer asked']);
$check('  the office cancels and is reminded of the refund', $value("SELECT CONCAT(status, '/', attention_code) FROM #__kaar_bookings WHERE id = {$second}") === 'cancelled/refund_due');
$check('phone bookings stay out of the operator\'s own list', $value("SELECT COUNT(*) FROM #__kaar_bookings WHERE source = 'phone' AND created_by > 0") !== '0' && $value("SELECT COUNT(*) FROM #__kaar_bookings WHERE source = 'phone' AND customer_id IS NOT NULL") === '0');

echo "Calendar\n";
$columns = implode(', ', array_diff(array_column($sql('SHOW COLUMNS FROM #__kaar_bookings'), 'Field'), ['id', 'reference', 'departure_at', 'status', 'customer_name', 'attention_code', 'idempotency_key']));
/** Copies a booking, so a long list or a conflict exists without hundreds of form posts. */
$copy = static function (int $from, string $name, string $departure, string $status) use ($sql, $db, $columns): int {
    $sql("INSERT INTO #__kaar_bookings (reference, departure_at, status, customer_name, {$columns}) SELECT CONCAT('KB-', UPPER(LEFT(MD5(UUID()), 24))), '{$departure}', '{$status}', '{$name}', {$columns} FROM #__kaar_bookings WHERE id = {$from}");

    return $db->insert_id ?: throw new \RuntimeException($db->error);
};
$utc = $depart->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s');

foreach (['Conflict One', 'Conflict Two'] as $name) {
    $trip = $copy($second, $name, $utc, 'allocated');
    $sql("INSERT INTO #__kaar_booking_resources (booking_id, resource_type, resource_id, status, created) SELECT {$trip}, 'vehicle', 1, 'allocated', NOW() FROM #__kaar_bookings WHERE id = {$trip}");
}

$see('double booking stands out', $view('calendar&date=' . $depart->format('Y-m-d')), '2 trips are double-booked', 'Conflict One', 'Double-booked', 'Continues', 'JK01AB1001');
$check('another week is calm', !str_contains($view('calendar&date=' . $depart->modify('+30 days')->format('Y-m-d'))->text(), 'double-booked'));

echo "Bookings desk\n";
/** SELECT statements that one screen runs. The first call warms Joomla's caches. */
$selects = static function (string $screen) use ($sql, $view): int {
    $view($screen);
    $count = static fn (): int => (int) $sql("SHOW GLOBAL STATUS LIKE 'Com_select'")[0]['Value'];
    $start = $count();
    $view($screen);

    return $count() - $start;
};
$short = $selects('bookings&queue=all');
$shortCustomers = $selects('vehicles');

for ($index = 0; $index < 300; $index++) {
    $copy($second, sprintf('Bulk %03d', $index), $depart->modify('+' . (10 + $index) . ' days')->format('Y-m-d H:i:s'), 'pending_admin_review');
}

for ($index = 0; $index < 100; $index++) {
    $sql("INSERT INTO #__kaar_vehicles (registration_number, vehicle_type_id, make, model, operational_status, compliance_status, state, created) VALUES ('JK09T" . (1000 + $index) . "', {$typeId}, 'Toyota', 'Innova', 'active', 'pending', 1, NOW())");
}

$long = $selects('bookings&queue=all');
$check("the bookings list runs as many queries for 300 more bookings ({$short} and {$long})", $long === $short);
$longCustomers = $selects('vehicles');
$check("the vehicle list too ({$shortCustomers} and {$longCustomers})", $longCustomers === $shortCustomers);
$page = $view('bookings&queue=action');
$check('one page shows 20 bookings', substr_count($page->body, '<th scope="row">') === 20 && str_contains($page->text(), 'bookings need you'), (string) substr_count($page->body, '<th scope="row">'));
$soonest = $page->text();
$check('the soonest trip comes first', strpos($soonest, 'Bulk 000') !== false && strpos($soonest, 'Bulk 000') < strpos($soonest, 'Bulk 001'));
$check('the next page continues', str_contains($view('bookings&queue=action&limitstart=20')->text(), 'Bulk 025'));
$filter = static function (string $screen, array $fields) use ($admin, $view): Browser {
    $view($screen);

    return $admin->post('?option=com_kaarbooking&view=' . $screen, ['filter' => $fields, 'limitstart' => 0, $admin->token() => 1]);
};
$see('search looks in every queue', $filter('bookings', ['search' => 'Ravi Menon']), 'Ravi Menon', 'Completed', '1 - 1 / 1');
$see('filters narrow the list', $filter('bookings', ['search' => '', 'status' => 'completed']), 'Asha Rao');
$check('  and leave out the rest', !str_contains($admin->text(), 'Bulk '));
$see('  a queue tab leaves the filter', $admin->get('?option=com_kaarbooking&view=bookings&filter[search]=&queue=action'), 'Bulk 000');
$see('nothing found is explained', $filter('bookings', ['search' => 'No such person']), 'Nothing matches your search or filters.');
$filter('bookings', ['search' => '']);
$see('vehicle search', $filter('vehicles', ['search' => 'JK09T1042']), 'JK09T1042', '1 - 1 / 1');
$filter('vehicles', ['search' => '']);

foreach (['vehicles', 'drivers', 'companies', 'packages', 'vehicletypes', 'priceplans', 'inspections', 'kyc', 'kyc&subject=customer', 'customers'] as $screen) {
    $page = $filter($screen, ['search' => "x'y%"]);
    $check('odd search text on ' . $screen, $page->status === 200 && str_contains($page->text(), 'Nothing matches'), 'HTTP ' . $page->status . ' ' . mb_substr($page->text(), 0, 600));
    $filter($screen, ['search' => '']);
}

$customer = $value('SELECT id FROM #__kaar_customers ORDER BY id LIMIT 1');
$see('customer profile', $view('customer&id=' . $customer), 'Srinagar to Leh', 'Only email confirmed', 'Change approval');
$see('suspending needs a reason', $admin->post('?option=com_kaarbooking&task=customers.decide', ['id' => $customer, 'decision' => 'suspended', $admin->token() => 1]), 'Write a reason');
$see('approval is saved', $admin->post('?option=com_kaarbooking&task=customers.decide', ['id' => $customer, 'decision' => 'approved', $admin->token() => 1]), 'The approval was saved.', 'Approved');
$see('readiness names what is missing', $view('onboarding'), 'Not ready', 'Add and check:');
$view('phonebooking');
$see('a refused phone booking keeps its answers', $admin->post('?option=com_kaarbooking&task=booking.createPhone', ['customer_name' => 'Kept Name', 'customer_phone' => '9847012345', 'service_type' => 'outstation_one_way', 'origin_text' => 'Srinagar', 'departure_at' => '', 'passengers' => 2, 'driver_mode' => 'with_driver', $admin->token() => 1]), 'New phone booking');
$check('  in the form', str_contains($admin->body, 'value="Kept Name"'), $admin->text());

echo "Limited permissions\n";
$clerkPassword = $db->real_escape_string(password_hash('Clerk-Pass-1234', PASSWORD_BCRYPT, ['cost' => 4]));
$sql("DELETE FROM #__users WHERE username = 'clerk'");
$sql("INSERT INTO #__users (name, username, email, password, registerDate, params) VALUES ('Clerk', 'clerk', 'clerk@example.test', '{$clerkPassword}', NOW(), '{}')");
$sql('INSERT INTO #__user_usergroup_map (user_id, group_id) VALUES (' . $value("SELECT id FROM #__users WHERE username = 'clerk'") . ', 7)');
$clerk = new Browser($site . '/administrator/index.php');
$clerk->get('');
$clerk->post('', ['username' => 'clerk', 'passwd' => 'Clerk-Pass-1234', 'option' => 'com_login', 'task' => 'login', $clerk->token() => 1]);
$see('a clerk without the papers permission works with the fleet', $clerk->get('?option=com_kaarbooking&view=vehicles'), 'JK01AB1001', 'Inspections');
$check('  but has no Papers tab', !preg_match('/view=kyc["&]/', $clerk->body));
$check('  and cannot open papers', $clerk->get('?option=com_kaarbooking&view=kyc')->status === 403);
$clerk->get('?option=com_kaarbooking&view=booking&id=' . $second);
$check('  or change a booking', !str_contains($clerk->body, 'task=booking.resolveAttention'), $clerk->text());

echo "\nAll {$checks} checks passed.\n";
