<?php

declare(strict_types=1);

/**
 * Checks the plugin inside a real, disposable WordPress that has the plugin active, against a Joomla test site on this computer.
 * Usage: KAAR_WP_TEST=1 KAAR_WP_PATH=/path/to/wordpress KAAR_E2E_URL=http://127.0.0.1:8099 php shortcodes.php
 */

getenv('KAAR_WP_TEST') === '1' || exit("Set KAAR_WP_TEST=1 to confirm that this WordPress is disposable.\n");
$site = rtrim((string) getenv('KAAR_E2E_URL'), '/');
parse_url($site, PHP_URL_HOST) === '127.0.0.1' || exit("Only 127.0.0.1 is allowed.\n");
$_SERVER += ['HTTP_HOST' => '127.0.0.1', 'REQUEST_URI' => '/', 'SERVER_NAME' => '127.0.0.1'];
require getenv('KAAR_WP_PATH') . '/wp-load.php';

$check = static function (string $name, bool $ok, mixed $detail = '') : void {
    echo $ok ? "  ok   {$name}\n" : "  FAIL {$name}\n" . print_r($detail, true) . "\n";
    $ok || exit(1);
};
$forget = static fn () => $GLOBALS['wpdb']->query("DELETE FROM {$GLOBALS['wpdb']->options} WHERE option_name LIKE '%\\_transient\\_%kaar\\_%'") !== false && wp_cache_flush();
$set = static function (string $url) use ($forget): void {
    update_option('kaar_booking_settings', Kaar_Booking_Connector::sanitize(['api_url' => $url, 'timeout' => 9]));
    $forget();
};
// WordPress does not fetch from this computer unless it is told to.
add_filter('http_request_host_is_external', '__return_true');
add_filter('http_allowed_safe_ports', static fn (array $ports): array => [...$ports, (int) parse_url($site, PHP_URL_PORT)]);
$requests = 0;
add_filter('pre_http_request', static function (mixed $answer) use (&$requests): mixed {
    $requests++;

    return $answer;
});

$set('');
$check('visitors see nothing before it is set up', do_shortcode('[kaar_booking_form][kaar_packages]') === '');
wp_set_current_user(1);
$check('the administrator sees what to do', str_contains(do_shortcode('[kaar_booking_form]'), 'enter the address'));
wp_set_current_user(0);
$check('the website address is enough', Kaar_Booking_Connector::sanitize(['api_url' => 'https://example.com/'])['api_url'] === 'https://example.com/api/index.php/v1/kaar');
$check('the full address stays as it is', Kaar_Booking_Connector::sanitize(['api_url' => 'https://example.com/shop/api/index.php/v1/kaar/'])['api_url'] === 'https://example.com/shop/api/index.php/v1/kaar');
$check('a script is not an address', Kaar_Booking_Connector::sanitize(['api_url' => 'javascript:alert(1)'])['api_url'] === '' || !str_contains(Kaar_Booking_Connector::sanitize(['api_url' => 'javascript:alert(1)'])['api_url'], 'javascript:'));

$set($site);
$packages = json_decode((string) file_get_contents($site . '/api/index.php/v1/kaar/packages', false, stream_context_create(['http' => ['header' => 'Accept: application/json']])), true)['data'];
$check('the test site has packages', $packages !== []);
$html = do_shortcode('[kaar_packages]');
$price = number_format($packages[0]['total']['amount'] / 100, 2);
$check('package with the price of the server', str_contains($html, esc_html($packages[0]['title'])) && str_contains($html, '₹' . $price), $html);
$check('  which includes tax', (float) $packages[0]['total']['amount'] / 100 >= (float) $packages[0]['base_price']);
$check('  answers are kept', do_shortcode('[kaar_packages]') === $html && $requests === 1, $requests);
$check('  limit', substr_count(do_shortcode('[kaar_packages limit="1"]'), '<article') === 1);
preg_match('/kaar-booking__primary" href="([^"]+)"/', $html, $link);
$check('  the link opens the booking page', str_contains((string) file_get_contents(html_entity_decode($link[1])), esc_html($packages[0]['title'])), $link);

$form = do_shortcode('[kaar_booking_form]');
preg_match('/action="([^"]+)"/', $form, $action);
preg_match_all('/name="([a-z]+)"/', $form, $names);
$day = wp_date('Y-m-d', time() + 5 * DAY_IN_SECONDS);
$filled = ['option' => 'com_kaarbooking', 'view' => 'booking', 'service' => 'outstation_round_trip', 'origin' => 'Dal "Lake"', 'destination' => 'Gulmarg', 'departure' => $day, 'passengers' => '3'];
$check('form has these fields', array_diff(array_keys($filled), $names[1]) === [], $names[1]);
$page = new DOMDocument();
@$page->loadHTML((string) file_get_contents(html_entity_decode($action[1]) . '?' . http_build_query($filled)));
$value = static fn (string $name): string => (new DOMXPath($page))->evaluate("string(//input[@name='{$name}']/@value)");
$check('  and the booking page is filled in', [$value('origin_text'), $value('destination_text'), $value('departure_at'), $value('passengers')] === ['Dal "Lake"', 'Gulmarg', $day . 'T09:00', '3'], [$value('origin_text'), $value('destination_text'), $value('departure_at'), $value('passengers')]);
$check('  with the trip type', (new DOMXPath($page))->evaluate("string(//select[@name='service_type']/option[@selected]/@value | //input[@name='service_type'][@checked]/@value)") === 'outstation_round_trip');

add_filter('pre_http_request', static fn (): WP_Error => new WP_Error('down', 'down'));
$forget();
$requests = 0;
$check('a booking site that is down gives a sentence', str_contains(do_shortcode('[kaar_packages]'), 'cannot be shown') && str_contains(do_shortcode('[kaar_packages]'), 'cannot be shown'));
$check('  and is not asked again at once', $requests === 1, $requests);
$check('  while the form still works', str_contains(do_shortcode('[kaar_booking_form]'), '<form'));

echo "\nAll checks passed.\n";
