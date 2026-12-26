# Kaar Booking 0.12.0

This release completes the API for scheduled bookings. It covers phase 3 of `RESTRUCTURE_PLAN_2026-12-25.md`. The office and website screens stay the same.

## Before you update

Back up the database and files. Updating from 0.9.x also converts booking times once, so read `RELEASE_0.10.0.md` first.

## After you update

1. Open **Options → API** and check **API requests per minute**. This setting now works; before, it did nothing.
2. If you use a load balancer or proxy, switch on **Behind Load Balancer** in Joomla's Global Configuration. Otherwise all visitors share one limit.
3. For drivers who will use the app, open the driver record and choose their **Joomla account**.

## For customers and the office

- The receipt now also shows payments that the office recorded, such as UPI. In 0.11.0 it showed online payments only.
- Driver locations older than the **Driver location retention** option, 30 days by default, are deleted by the scheduled task **Kaar Booking queue cleanup**. Before, this option did nothing.

## New in the API

- `POST /estimates`: indicative prices, without signing in.
- `GET /bookings`: a customer's bookings with a status filter and pages.
- `GET /bookings/{reference}`: now also quote, payments, vehicle, driver and what cancelling would do.
- `GET /bookings/{reference}/quote` and `POST /bookings/{reference}/cancel`.
- `GET /driver/trips`, and `start` and `complete` for the assigned driver.
- `Idempotency-Key` on `POST /bookings`: repeating a request returns the first booking, even when both arrive at the same moment.
- Limits per minute for each customer and each address, with `Retry-After`. Code checks are limited to ten a minute for each email address.
- Errors follow RFC 9457. The old `code`, `message` and `error` fields stay.
- `openapi.yaml` describes every route. Tests compare real answers with it.

A driver can start a trip from six hours before departure, when the papers are valid and the office has no open question about the booking. The office can still start any trip.

## Changes that can affect a client

- `departureAt` and `returnAt` need an offset, for example `+05:30`. A time without one now gets 422.
- Error responses have the type `application/problem+json`.
- A sixth booking request in an hour gets 429. It was 422.

The Flutter app and the WordPress plugin in this repository send no booking times and read only the fields that stay, so they need no change.

## Payments

- A payment event that was cut off, for example by a restart, is handled when Razorpay sends it again. Before, it stayed stuck.
- An event for an order that this site did not create is accepted, written to the log and ignored. Before, the refusals could make Razorpay switch the webhook off.

## Migration

`0.12.0.sql` adds `request_key` and `request_hash` to bookings, `claimed_at` to webhook events, and the table `#__kaar_rate_limits`. No existing data changes.

## Known limits

- The office sets up drivers; the API cannot register one.
- There is no route to list or end sessions on other devices.
- Realtime rides stay switched off and are not in `openapi.yaml`.
- The Flutter app does not use the new routes yet. That is phase 4.
- See `RELEASE_0.11.0.md` and `RELEASE_0.10.0.md` for the limits that still apply.
