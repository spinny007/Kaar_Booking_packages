<?php

declare(strict_types=1);

/** Settings and helpers that every end-to-end journey uses. Refuses anything but a disposable site on this computer. */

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
