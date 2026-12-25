# Kaar Booking 0.10.0

This release makes one booking work from request to completed trip, using the screens an operator already has. It covers phase 1 of `RESTRUCTURE_PLAN_2026-12-25.md`: car with driver, paid in full.

## Before you update

1. **Back up the database.** The update changes stored booking times once (see below).
2. **Set the time zone** in **System → Global Configuration → Server → Website Time Zone**. Earlier versions saved the times typed on the website and phone forms as if they were UTC. The update converts those bookings using this setting. If it is wrong during the update, those times will be wrong.
3. Note that the **deposit** and **hold time** options are gone. Customers now pay the full amount.

## After you update

1. Create a scheduled task under **System → Manage → Scheduled Tasks** of type **Kaar Booking messages**, running every five minutes. Emails are normally sent at once. This task retries failed ones and sends document reminders.
2. In **Kaar Booking → Options**, check **Office email** and **Business time zone**.
3. Add **Vehicle Types**, then **Price Plans**. Price plans fill in the quote form.
4. If any program used a Joomla API token to call the protected Kaar routes, change it to a Kaar access token. See `API_CONTRACT.md`.

## What changed

- **Edit screens** for vehicle types, price plans, vehicles, drivers, companies and packages.
- **One booking screen** that shows the next step: set price, record payment, confirm and assign, start, complete.
- **Quotes** with distance, minimum distance, driver allowance, tolls, discount and tax. A new quote replaces the old one.
- **Customer page** opened by a signed link in the email, for website, phone and app bookings. The customer can see the price, pay online or by UPI, and see the vehicle and driver. The link stops working 30 days after the trip.
- **Emails** for request, quote, payment, confirmation, change of vehicle or driver, and cancellation. Drivers and the office get their own.
- **Confirm and assign** is one action. The vehicle or driver can be changed later with a reason.
- **Drivers** can only be activated when their required documents are verified.

## Fixes

- Package links open the booking form for that package.
- Times are stored in UTC and shown in the business time zone.
- An inspection result no longer overwrites the vehicle's document status.
- A payment that arrives after cancellation, a second payment, or a payment of an old price is recorded and flagged to the office. It never reopens the booking.
- API responses now carry their documented headers.
- The API accepts `Accept: application/json`. Joomla refused it before, which blocked the mobile app and the WordPress plugin.
- New customers can register in the app. Account creation always failed before.
- The vehicle, driver and package lists show their records when no filter is set.
- Errors are written to `administrator/logs/com_kaarbooking.php`.

## Security

- Kaar access tokens work on Kaar routes only. Before, a token could be used on every Joomla API route the account could reach.
- Accounts with administrator access cannot sign in with an emailed code.
- The `API Authentication - Kaar Booking` plugin is retired. The update turns it off; leave it off.
- Customers no longer need Joomla's `core.login.api` permission.

## Migration

`0.10.0.sql` adds `operator_id` to core records, `phone` and `email` to drivers, `access_nonce` to bookings, `booking_id`, `status` and `created_by` to quotes, and the `#__kaar_price_plans` table. The installer then converts booking times in one transaction and deletes files that this version replaced.

## Known limits

- Tested on Joomla 6.2.2 with MySQL 8.4 and PHP 8.5. On PHP 8.3 only the update and opening the screens were checked. Joomla 5 has not been tested.
- Online payment was tested against a local stand-in for Razorpay, not Razorpay itself. Run one test-mode payment, including its webhook, before going live.
- Refunds are made in Razorpay or by bank. Kaar Booking flags them and records what was done.
- Emails and customer screens are in English only.
