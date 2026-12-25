# Kaar Booking API contract

## Stability boundary

`/api/index.php/v1/kaar` is the supported contract root. Existing routes remain available in 0.10. Breaking field or state changes require a new API version; additions are backward-compatible.

Every response includes:

- `meta.apiVersion` and `X-Kaar-API-Version`;
- `meta.requestId` and `X-Request-ID` for support correlation;
- `Cache-Control: no-store` and `X-Content-Type-Options: nosniff`.

Collections use `data: []` and `meta.pagination` with `limit`, `offset`, `count`, and `total` when known. Clients must ignore unknown fields.

Errors retain the compatibility `code` and `message` fields and also include `error.status`, `error.code`, and `error.detail`. Sensitive implementation details are never returned.

## Discovery

`GET v1/kaar/system` is public and returns contract version, service health, the manual-confirmation invariant, and enabled capabilities. It does not expose credentials or infrastructure details.

`GET v1/kaar/config` is the public client configuration surface. Server-side configuration and secrets are never returned.

## Security model

Public routes are limited to system/configuration and published catalogue reads, OTP challenge/verification, and verified payment webhooks. Customer, booking, KYC, driver, location, and payment actions require a Kaar access token (`Authorization: Bearer kba_…`) or a provider signature. Object ownership is checked on every request.

From 0.10.0 the Kaar controllers check the token themselves. Kaar tokens do not work on other Joomla API routes, Joomla API tokens do not work on protected Kaar routes, and accounts with administrator access cannot sign in with an emailed code.

OTP, access and refresh tokens are accepted only over HTTPS in production. Tokens are stored server-side as hashes, are scoped to a device/session, and use administrator-configured TTLs within server safety bounds.

## Bookings

`POST v1/kaar/bookings` accepts `serviceType`, `origin`, `destination`, `departureAt`, `returnAt`, `passengers`, `vehicleTypeId`, `packageId`, `driverMode`, `phone` and `stops`. `returnAt` is required for `outstation_round_trip`. Send times with an offset, for example `2027-01-10T09:00:00+05:30`. A time without an offset is read in the business time zone. Times in responses are UTC.

| Status | Code | Meaning |
|---|---|---|
| 400 | `invalid_json` | The body is not valid JSON |
| 401 | `authentication_required` | The token is missing, expired or revoked |
| 404 | `not_found` | No such booking, or it belongs to someone else |
| 409 | `not_payable` | The booking is not waiting for payment, or the quote has expired |
| 409 | `payment_not_verified` | The payment is not captured yet, or its signature is wrong |
| 422 | `invalid_departure`, `invalid_field` | `errors` maps the field name to a message |
| 502 | `provider_error`, `payment_mismatch` | The payment provider could not be used or its answer did not match |

Asking for a payment order twice returns the same order until the price changes.

## Booking invariant

Scheduled booking payment never confirms fleet service. A captured payment moves the booking to `paid_pending_confirmation`; an authorised administrator must review, confirm, and allocate it.
