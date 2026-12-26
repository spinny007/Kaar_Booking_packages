# Kaar Booking test plan

## Automated commands

- Joomla package, manifest, schema, privacy and PHP syntax checks: `verify.ps1 -PhpPath <php.exe>`
- PHP domain unit tests: `php vendor/bin/phpunit --configuration phpunit.xml.dist`
- End-to-end booking journeys: `php tests/E2e/phase1.php`, then `phase2.php` and `phase3.php` (setup below)
- Accessibility and keyboard-only journeys in a real browser: `node tests/E2e/accessibility.mjs` (setup below)
- Flutter static analysis: `flutter analyze`
- Flutter authentication/API tests: `flutter test`

Development dependencies are locked by `Joomla/composer.lock` and `Android/pubspec.lock`. Generated dependency directories and build outputs are intentionally excluded from version control.

`verify.ps1` is the local release gate. PHP lint and PHPUnit run when a PHP executable and Composer dependencies are available; structural, XML, schema, route, privacy, and archive checks always run.

## End-to-end test

`tests/E2e/phase1.php` uses the real pages, forms, emails and API of a running Joomla. It sets up a fleet on an empty site, then runs a website booking with online payment, a phone booking paid by UPI, a cancellation with a late payment, a package link and the mobile API.

**It writes to the site.** It only accepts `127.0.0.1` addresses, needs `KAAR_E2E=1` and stops if the site has any bookings. Use a disposable Joomla with its own database.

1. Install Joomla and the package. Set the site to send mail to a local Mailpit, and set `$live_site` in `configuration.php` to the test address, because Joomla cannot work out its address under PHP's built-in server.
2. Set the variables below in the shell that starts both PHP servers and the test.
3. Start `php -S 127.0.0.1:8099 -t <joomla folder>` and `php -S 127.0.0.1:8098 tests/E2e/razorpay-stub.php`.
4. Run `php tests/E2e/phase1.php`, then `php tests/E2e/phase2.php`. The second one continues on the same site: estimates, My bookings, receipt, cancellation, calendar, limited permissions, and the same number of queries for a short and a long list.
5. Run `php tests/E2e/phase3.php` on the site as phase 1 left it. It needs the Composer development packages. Every API response is compared with `openapi.yaml`, and every described operation must succeed at least once. To send requests at the same moment, start a second PHP server for the same site and set `KAAR_E2E_URLS_TOGETHER`; without it those checks are skipped and the test says so.
6. Run `node tests/E2e/accessibility.mjs website` and `node tests/E2e/accessibility.mjs administrator`. They may run at the same time. Each screen is checked with axe-core against WCAG 2.2 A and AA in light mode, dark mode and at 360 pixels. A booking and a quote are then completed without a mouse. Automated checks do not replace a test with a screen reader.

| Variable | Example |
|---|---|
| `KAAR_E2E` | `1` |
| `KAAR_E2E_URL` | `http://127.0.0.1:8099` |
| `KAAR_E2E_CONFIG` | full path of the site's `configuration.php` |
| `KAAR_E2E_ADMIN_USER`, `KAAR_E2E_ADMIN_PASSWORD` | a Super User of the test site |
| `KAAR_E2E_MAILPIT` | `http://127.0.0.1:8025` |
| `KAAR_E2E_RAZORPAY_KEY_ID` | `rzp_test_stub` |
| `KAAR_E2E_URLS_TOGETHER` | `http://127.0.0.1:8099,http://127.0.0.1:8096` |
| `KAAR_E2E_AXE` | full path of `axe.min.js` from the npm package `axe-core` |
| `KAAR_E2E_BROWSER` | full path of Edge or Chrome |
| `KAAR_RAZORPAY_API_BASE` | `http://127.0.0.1:8098/` |
| `KAAR_RAZORPAY_KEY_SECRET`, `KAAR_RAZORPAY_WEBHOOK_SECRET` | any test values |

The stub shows that Kaar Booking handles Razorpay's documented messages. It is not evidence that a real account works, so a Razorpay test-mode payment is still required before release.

## Automated suites required before production

- Unit: booking transitions, pricing snapshots/rules, availability overlap, compliance expiry boundaries, OTP verification, token issue/rotation/reuse, cancellation/refund rules.
- Integration: clean install and upgrade on Joomla 6 and latest Joomla 5, database transactions, concurrent resource/seat holds, task execution, mail/push/payment adapters.
- API: public-route allowlist, authentication, role and object ownership, validation, rate limits, idempotency, pagination, token expiry/logout/refresh reuse.
- Security: OTP enumeration/brute force, bearer-token leakage, forged/replayed webhooks, KYC MIME/upload attacks, KYC preview authorization/no-store/expiry, absence of download/export paths, log redaction.
- UI: keyboard, focus, RTL, 200%/400% zoom, mobile/narrow Metro columns, two instances per page, details hidden/visible with Book persistent.
- End-to-end: future vehicle request → manual review → payment → manual confirmation → allocation; two-day bus package; KYC verify/delete; ride request → driver arrival → trip → cancellation; WordPress handoff.

Provider-dependent tests must run against sandbox accounts and local fakes. A provider stub returning success is not acceptable evidence for payment, messaging, OCR, maps, or realtime dispatch.
