<?php

declare(strict_types=1);

/**
 * Plays the office while the app test runs on an Android device: sends a price, assigns a vehicle and issues the invoice.
 * Start it before Android/integration_test/journey_test.dart. It ends after the invoice, or after half an hour.
 */

namespace KaarBooking\Tests\E2e;

require __DIR__ . '/common.php';

$options = json_decode($value("SELECT params FROM #__extensions WHERE element = 'com_kaarbooking'"), true) ?: [];
$options = ['api_rate_limit_per_minute' => 600, 'invoice_seller_name' => 'Kaar Test Travels', 'invoice_seller_address' => 'Srinagar'] + $options;
$sql("UPDATE #__extensions SET params = '" . $db->real_escape_string(json_encode($options, JSON_UNESCAPED_UNICODE)) . "' WHERE element = 'com_kaarbooking'");
$sql("DELETE FROM #__users WHERE email IN ('app-customer@example.test', 'app-driver@example.test')");
$sql('DELETE FROM #__kaar_otp_challenges');
$sql('DELETE FROM #__kaar_rate_limits');

// The driver has an account that the office has linked to the driver record.
$api = new Browser($site . '/api/index.php/v1/kaar');
$api->json('POST', '/auth/challenge', ['email' => 'app-driver@example.test'], []);
preg_match('/\b\d{6}\b/', (string) ($message('app-driver@example.test', 'verification code')['Text'] ?? ''), $code);
$check('driver account', $api->json('POST', '/auth/verify', ['email' => 'app-driver@example.test', 'otp' => $code[0] ?? '', 'deviceName' => 'Test', 'dateOfBirth' => '1990-01-01'], [])->status === 200, $api->body);
$sql("UPDATE #__kaar_drivers SET user_id = (SELECT id FROM #__users WHERE email = 'app-driver@example.test') WHERE id = 1");
$sql('DELETE FROM #__kaar_otp_challenges');

$newest = (int) $value('SELECT COALESCE(MAX(id), 0) FROM #__kaar_bookings');
echo "Ready for the app\n";
$done = [];

// The app may have to be built first.
for ($end = time() + 1800; time() < $end; sleep(1)) {
    [$booking] = $sql("SELECT id, reference, status, payment_status FROM #__kaar_bookings WHERE id > {$newest} ORDER BY id LIMIT 1") ?: [null];

    if (!$booking || isset($done[$booking['status']])) {
        continue;
    }

    $id = (int) $booking['id'];
    $done[$booking['status']] = true;

    // An office needs a moment. The app checks the page that the customer sees until then.
    if ($booking['status'] !== 'completed') {
        sleep(8);
    }

    if ($booking['status'] === 'pending_admin_review') {
        $check('one booking arrived', (int) $value("SELECT COUNT(*) FROM #__kaar_bookings WHERE id > {$newest}") === 1);
        $check('price', str_contains($act($id, 'quote', ['price' => ['baseFare' => 10000, 'days' => 1, 'taxPercent' => 5], 'valid_hours' => 48, 'deposit_percent' => 30])->text(), '₹3,150.00'), $admin->text());
    }

    if ($booking['status'] === 'paid_pending_confirmation') {
        $check('deposit arrived', $booking['payment_status'] === 'part_paid', $booking['payment_status']);
        // The trip is today, so that the driver can start it.
        $sql("UPDATE #__kaar_bookings SET departure_at = UTC_TIMESTAMP() + INTERVAL 2 HOUR WHERE id = {$id}");
        $check('assigned', str_contains($act($id, 'assign', ['vehicle_id' => 1, 'driver_id' => 1])->text(), 'confirmed and assigned'), $admin->text());
        $sql('DELETE FROM #__kaar_otp_challenges');
    }

    if ($booking['status'] === 'completed') {
        $check('the app paid the balance', $booking['payment_status'] === 'paid', $booking['payment_status']);
        $check('invoice', str_contains($act($id, 'invoice', ['buyer' => ['name' => 'App customer', 'address' => '', 'taxId' => '']])->text(), 'The invoice was issued'), $admin->text());
        $sql('DELETE FROM #__kaar_otp_challenges');
        exit(0);
    }
}

exit("The app did not finish. Last seen: " . implode(', ', array_keys($done)) . "\n");
