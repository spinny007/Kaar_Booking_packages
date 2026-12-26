<?php
/**
 * Plugin Name: Kaar Booking Connector
 * Description: Shows the booking form and tour packages of a Joomla site that runs Kaar Booking.
 * Version: 0.13.0
 * Requires at least: 6.5
 * Requires PHP: 8.1
 * License: GPL-2.0-or-later
 * Text Domain: kaar-booking
 */

declare(strict_types=1);

defined('ABSPATH') || exit;

/** Only shows and forwards. Prices, availability and bookings stay with the Joomla site. */
final class Kaar_Booking_Connector
{
    private const VERSION = '0.13.0';
    private const OPTION = 'kaar_booking_settings';
    private const API_PATH = '/api/index.php/v1/kaar';

    public static function boot(): void
    {
        add_action('admin_menu', [self::class, 'admin_menu']);
        add_action('admin_init', [self::class, 'register_settings']);
        add_action('wp_enqueue_scripts', [self::class, 'register_assets']);
        add_shortcode('kaar_booking_form', [self::class, 'booking_form']);
        add_shortcode('kaar_packages', [self::class, 'packages']);
    }

    public static function admin_menu(): void
    {
        add_options_page(__('Kaar Booking', 'kaar-booking'), __('Kaar Booking', 'kaar-booking'), 'manage_options', 'kaar-booking', [self::class, 'settings_page']);
    }

    public static function register_settings(): void
    {
        register_setting('kaar_booking', self::OPTION, ['type' => 'array', 'sanitize_callback' => [self::class, 'sanitize']]);
    }

    /** @return array{api_url: string, timeout: int} */
    public static function sanitize(mixed $value): array
    {
        $value = is_array($value) ? $value : [];
        $url = rtrim(esc_url_raw(trim((string) ($value['api_url'] ?? '')), ['https', 'http']), '/');

        // People also enter the address of the website itself.
        if ($url !== '' && !str_ends_with($url, self::API_PATH)) {
            $url .= self::API_PATH;
        }

        return ['api_url' => $url, 'timeout' => max(2, min(20, (int) ($value['timeout'] ?? 8)))];
    }

    public static function register_assets(): void
    {
        wp_register_style('kaar-booking', plugins_url('assets/kaar-booking.css', __FILE__), [], self::VERSION);
    }

    public static function settings_page(): void
    {
        if (!current_user_can('manage_options')) {
            return;
        }

        $settings = self::settings();
        ?>
        <div class="wrap">
            <h1><?php esc_html_e('Kaar Booking', 'kaar-booking'); ?></h1>
            <?php if ($settings['api_url'] !== '') : ?>
                <?php $connected = self::get('system') !== null; ?>
                <div class="notice inline <?php echo $connected ? 'notice-success' : 'notice-error'; ?>"><p>
                    <?php echo $connected ? esc_html__('Connected to the booking site.', 'kaar-booking') : esc_html__('The booking site does not answer. Check the address.', 'kaar-booking'); ?>
                </p></div>
            <?php endif; ?>
            <form method="post" action="options.php">
                <?php settings_fields('kaar_booking'); ?>
                <table class="form-table" role="presentation">
                    <tr>
                        <th scope="row"><label for="kaar-api"><?php esc_html_e('Address of the Joomla site', 'kaar-booking'); ?></label></th>
                        <td><input id="kaar-api" class="regular-text" type="url" required name="<?php echo esc_attr(self::OPTION); ?>[api_url]" value="<?php echo esc_attr($settings['api_url']); ?>" placeholder="https://example.com"></td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="kaar-timeout"><?php esc_html_e('Seconds to wait for an answer', 'kaar-booking'); ?></label></th>
                        <td><input id="kaar-timeout" type="number" min="2" max="20" name="<?php echo esc_attr(self::OPTION); ?>[timeout]" value="<?php echo (int) $settings['timeout']; ?>"></td>
                    </tr>
                </table>
                <?php submit_button(); ?>
            </form>
            <p><?php esc_html_e('Shortcodes:', 'kaar-booking'); ?> <code>[kaar_booking_form]</code> <code>[kaar_packages limit="6" show_details="1"]</code></p>
        </div>
        <?php
    }

    public static function booking_form(): string
    {
        $action = self::booking_page();

        if ($action === '') {
            return self::not_set_up();
        }

        wp_enqueue_style('kaar-booking');
        $services = [
            'outstation_one_way' => __('One way', 'kaar-booking'),
            'outstation_round_trip' => __('Round trip', 'kaar-booking'),
            'airport' => __('Airport', 'kaar-booking'),
            'hourly' => __('By the hour', 'kaar-booking'),
            'half_day' => __('Half day', 'kaar-booking'),
            'full_day' => __('Full day', 'kaar-booking'),
            'wedding_event' => __('Wedding or event', 'kaar-booking'),
        ];
        ob_start();
        ?>
        <div class="kaar-booking">
            <form class="kaar-booking__form" action="<?php echo esc_url($action); ?>" method="get">
                <input type="hidden" name="option" value="com_kaarbooking">
                <input type="hidden" name="view" value="booking">
                <div class="kaar-booking__fields">
                    <label><?php esc_html_e('Trip type', 'kaar-booking'); ?>
                        <select name="service">
                            <?php foreach ($services as $code => $name) : ?><option value="<?php echo esc_attr($code); ?>"><?php echo esc_html($name); ?></option><?php endforeach; ?>
                        </select>
                    </label>
                    <label><?php esc_html_e('From', 'kaar-booking'); ?><input name="origin" maxlength="500" required></label>
                    <?php // Some trips have no destination. The next page asks for it when it is needed. ?>
                    <label><?php esc_html_e('To', 'kaar-booking'); ?><input name="destination" maxlength="500"></label>
                    <label><?php esc_html_e('Departure', 'kaar-booking'); ?><input type="date" name="departure" min="<?php echo esc_attr(wp_date('Y-m-d')); ?>" required></label>
                    <label><?php esc_html_e('Passengers', 'kaar-booking'); ?><input type="number" name="passengers" min="1" max="100" value="1" required></label>
                </div>
                <button class="kaar-booking__primary" type="submit"><?php esc_html_e('See vehicles and prices', 'kaar-booking'); ?></button>
            </form>
        </div>
        <?php
        return (string) ob_get_clean();
    }

    public static function packages(mixed $atts = []): string
    {
        $page = self::booking_page();

        if ($page === '') {
            return self::not_set_up();
        }

        wp_enqueue_style('kaar-booking');
        $atts = shortcode_atts(['limit' => 6, 'show_details' => '1'], is_array($atts) ? $atts : [], 'kaar_packages');
        $packages = self::get('packages');

        if (!$packages) {
            $text = $packages === null ? __('Packages cannot be shown at the moment.', 'kaar-booking') : __('There are no packages at the moment.', 'kaar-booking');

            return '<p>' . esc_html($text) . '</p>';
        }

        ob_start();
        ?>
        <div class="kaar-booking kaar-booking__package-grid">
            <?php foreach (array_slice($packages, 0, max(1, min(24, (int) $atts['limit']))) as $package) : ?>
                <?php $included = array_filter((array) ($package['items'] ?? []), static fn ($item): bool => ($item['item_type'] ?? '') === 'included'); ?>
                <article class="kaar-booking__package-card">
                    <?php if (!empty($package['images'][0])) : ?><img src="<?php echo esc_url($package['images'][0]); ?>" alt="" loading="lazy"><?php endif; ?>
                    <div class="kaar-booking__package-body">
                        <h3><?php echo esc_html((string) ($package['title'] ?? '')); ?></h3>
                        <p><?php echo esc_html(self::duration((int) ($package['duration_days'] ?? 1), (int) ($package['duration_nights'] ?? 0))); ?></p>
                        <?php if (!empty($package['summary'])) : ?><p><?php echo esc_html($package['summary']); ?></p><?php endif; ?>
                        <?php if ($atts['show_details'] === '1' && $included) : ?>
                            <details>
                                <summary><?php esc_html_e('What is included', 'kaar-booking'); ?></summary>
                                <ul><?php foreach ($included as $item) : ?><li><?php echo esc_html((string) ($item['title'] ?? '')); ?></li><?php endforeach; ?></ul>
                            </details>
                        <?php endif; ?>
                        <?php if (isset($package['total']['amount'])) : ?><p class="kaar-booking__price"><?php echo esc_html(self::price($package)); ?></p><?php endif; ?>
                    </div>
                    <a class="kaar-booking__primary" href="<?php echo esc_url(add_query_arg(['option' => 'com_kaarbooking', 'view' => 'booking', 'package_id' => (int) ($package['id'] ?? 0)], $page)); ?>">
                        <?php esc_html_e('Book', 'kaar-booking'); ?><span class="screen-reader-text"> <?php echo esc_html((string) ($package['title'] ?? '')); ?></span>
                    </a>
                </article>
            <?php endforeach; ?>
        </div>
        <?php
        return (string) ob_get_clean();
    }

    private static function duration(int $days, int $nights): string
    {
        /* translators: %s: number of days */
        $text = sprintf(_n('%s day', '%s days', $days, 'kaar-booking'), number_format_i18n($days));

        if ($nights < 1) {
            return $text;
        }

        /* translators: %s: number of nights */
        $night = sprintf(_n('%s night', '%s nights', $nights, 'kaar-booking'), number_format_i18n($nights));

        /* translators: 1: days, for example "3 days"; 2: nights, for example "2 nights" */
        return sprintf(__('%1$s, %2$s', 'kaar-booking'), $text, $night);
    }

    /** @param array<string, mixed> $package The Joomla site has already added tax. */
    private static function price(array $package): string
    {
        $currency = (string) ($package['total']['currency'] ?? '');
        $amount = ($currency === 'INR' ? '₹' : $currency . ' ') . number_format_i18n((int) $package['total']['amount'] / 100, 2);

        return ($package['booking_mode'] ?? '') === 'per_seat'
            /* translators: %s: price */
            ? sprintf(__('%s per person, with tax', 'kaar-booking'), $amount)
            /* translators: %s: price */
            : sprintf(__('%s with tax', 'kaar-booking'), $amount);
    }

    /** @return array{api_url: string, timeout: int} */
    private static function settings(): array
    {
        return array_merge(['api_url' => '', 'timeout' => 8], (array) get_option(self::OPTION, []));
    }

    private static function booking_page(): string
    {
        $url = rtrim(self::settings()['api_url'], '/');

        return $url === '' ? '' : preg_replace('~' . preg_quote(self::API_PATH, '~') . '$~', '', $url) . '/index.php';
    }

    /** Visitors see nothing; the person who can fix it sees why. */
    private static function not_set_up(): string
    {
        return current_user_can('manage_options') ? '<p>' . esc_html__('Kaar Booking: enter the address of the Joomla site under Settings, Kaar Booking.', 'kaar-booking') . '</p>' : '';
    }

    /**
     * Answers are kept for five minutes. A failure is kept for half a minute, so that a slow booking site does not slow down every page here.
     *
     * @return array<mixed>|null Null when the booking site gave no usable answer
     */
    private static function get(string $path): ?array
    {
        $settings = self::settings();
        $url = rtrim($settings['api_url'], '/') . '/' . $path;
        $key = 'kaar_' . md5(self::VERSION . $url);
        $cached = get_transient($key);

        if (is_array($cached)) {
            return $cached['data'];
        }

        $response = wp_safe_remote_get($url, ['timeout' => (int) $settings['timeout'], 'headers' => ['Accept' => 'application/json']]);
        $answer = wp_remote_retrieve_response_code($response) === 200 ? json_decode(wp_remote_retrieve_body($response), true) : null;
        $data = is_array($answer) && is_array($answer['data'] ?? null) ? $answer['data'] : null;
        set_transient($key, ['data' => $data], $data === null ? 30 : 5 * MINUTE_IN_SECONDS);

        return $data;
    }
}

Kaar_Booking_Connector::boot();
