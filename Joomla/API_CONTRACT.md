# Kaar Booking API contract

`openapi.yaml` describes every route, field and status. This page explains the rules behind it.

## Stability boundary

`/api/index.php/v1/kaar` is the supported contract root. Existing routes remain available. Breaking field or state changes require a new API version; additions are backward-compatible.

Every response includes:

- `meta.apiVersion` and `X-Kaar-API-Version`;
- `meta.requestId` and `X-Request-ID` for support correlation;
- `Cache-Control: no-store` and `X-Content-Type-Options: nosniff`.

Collections use `data: []` and `meta.pagination`. `GET /bookings` continues with `cursor` and `nextCursor`; vehicle types use `limit`, `offset`, `count` and `total`. Clients must ignore unknown fields.

Money is `{"amount": 525000, "currency": "INR"}`, an integer in the smallest unit. Times in requests need an offset. Times in responses are UTC and end in `Z`.

The snake_case fields of `GET /bookings/{reference}`, such as `departure_at` and `total_amount`, are deprecated. They stay for the life of v1.

## Errors

Errors are `application/problem+json` (RFC 9457) with `status`, `title`, `detail`, a stable `code`, `requestId` and, for wrong fields, `errors`. The older `message` and `error` fields stay through v1. Decide by `code`, and show `detail` to people. Sensitive implementation details are never returned; the log holds them under the request id.

A path that does not exist, or that is switched off in Options, is answered by Joomla itself in Joomla's own error format.

## Limits

The option **API requests per minute** counts per signed-in customer. Visitors are counted per address, with five times the limit for reading, because phones on a mobile network share addresses. The answer is 429 with `Retry-After`. Payment events are not limited.

One email address can send five booking requests an hour, and codes for one address can be checked ten times a minute.

## Repeating a request

Send `Idempotency-Key` with `POST /bookings`: a new random value, such as a UUID, for each booking a person makes. When no answer arrives, send the same body with the same key again. You get the first booking with its status now. The key is stored with the booking, so it never expires and cannot be separated from it by a crash. The same key with a different body gets `idempotency_key_reused`.

Cancelling, starting and completing are safe to repeat without a key.

## Discovery

`GET v1/kaar/system` is public and returns contract version, service health, the manual-confirmation invariant, and enabled capabilities. It does not expose credentials or infrastructure details.

`GET v1/kaar/config` is the public client configuration surface. Server-side configuration and secrets are never returned.

## Security model

Public routes are limited to system/configuration and published catalogue reads, estimates, OTP challenge/verification, and verified payment webhooks. Customer, booking, KYC, driver, location, and payment actions require a Kaar access token (`Authorization: Bearer kba_…`) or a provider signature. Object ownership is checked on every request.

From 0.10.0 the Kaar controllers check the token themselves. Kaar tokens do not work on other Joomla API routes, Joomla API tokens do not work on protected Kaar routes, and accounts with administrator access cannot sign in with an emailed code.

OTP, access and refresh tokens are accepted only over HTTPS in production. Tokens are stored server-side as hashes, are scoped to a device/session, and use administrator-configured TTLs within server safety bounds.

## Bookings

`POST v1/kaar/bookings` accepts `serviceType`, `origin`, `destination`, `departureAt`, `returnAt`, `passengers`, `vehicleTypeId`, `packageId`, `driverMode`, `phone` and `stops`. `returnAt` is required for `outstation_round_trip`. Send times with an offset, for example `2027-01-10T09:00:00+05:30`. From 0.12.0 a time without one is refused.

`cancellation` on a booking says what `POST /bookings/{reference}/cancel` would do now: `cancel` at once, `request` it from the office because you still hold the customer's money, or `none`.

| Status | Code | Meaning |
|---|---|---|
| 400 | `invalid_json` | The body is not a valid JSON object |
| 400 | `invalid_idempotency_key`, `invalid_cursor` | The header or cursor cannot be used |
| 401 | `authentication_required` | The token is missing, expired or revoked |
| 403 | `driver_profile_required` | The account has no active driver record |
| 404 | `not_found` | No such booking, or it belongs to someone else |
| 404 | `no_quote` | The office has not sent a price yet |
| 404 | `no_invoice` | No invoice has been issued |
| 409 | `not_payable` | Nothing can be paid now, the quote has expired, or this `choice` is not offered |
| 409 | `payment_not_verified` | The payment is not captured yet, or its signature is wrong |
| 409 | `not_cancellable`, `invalid_trip_state` | The booking or trip is not in a state that allows this |
| 409 | `event_in_progress`, `event_conflict` | Payment event only: being handled now, or its id was used for other content |
| 422 | `idempotency_key_reused` | The key belongs to a different request |
| 422 | `invalid_departure`, `invalid_field` | `errors` maps the field name to a message |
| 429 | `too_many_requests` | Wait the seconds in `Retry-After` |
| 500 | `internal_error` | Unexpected; quote the `requestId` to support |
| 502 | `provider_error`, `payment_mismatch` | The payment provider could not be used or its answer did not match |

Asking for a payment order twice returns the same order until the price or the amount paid changes.

## Money on a booking

`paid` is payments minus refunds. `balance` is what the customer still has to pay for this trip, and is zero after it is cancelled. `paymentChoices` lists what can be paid now, each with a `code` and `total`: `deposit` and `full` before the first payment, `balance` after it. Send the `code` as `choice` with `POST /payments/razorpay/order`. Show these amounts; do not calculate them.

A refund has the status `created` (no answer from the provider yet), `pending`, `processed` or `failed`. A failed refund does not count.

`GET /bookings/{reference}/invoice` returns the invoice as it was issued. `invoice` on the booking is null until then.

## Driver trips

`GET /driver/trips` lists the assigned and running trips of the driver whose record is linked to the signed-in account. `action` says whether the driver can `start` or `complete` now, and `problem` why not. A trip can be started from six hours before departure, with valid papers and no open question at the office. The customer's phone number disappears when the trip is complete.

## Booking invariant

Scheduled booking payment never confirms fleet service. A captured payment moves the booking to `paid_pending_confirmation`; an authorised administrator must review, confirm, and allocate it.
