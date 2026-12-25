# Kaar Booking API contract

## Stability boundary

`/api/index.php/v1/kaar` is the supported contract root. Existing routes remain available throughout the 0.9 migration. Breaking field or state changes require a new API version; additions are backward-compatible.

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

Public routes are limited to system/configuration and published catalogue reads, OTP challenge/verification, and verified payment webhooks. Customer, booking, KYC, driver, location, and payment actions require authentication or provider signature checks. Joomla ACL and object ownership checks remain authoritative.

OTP, access and refresh tokens are accepted only over HTTPS in production. Tokens are stored server-side as hashes, are scoped to a device/session, and use administrator-configured TTLs within server safety bounds.

## Booking invariant

Scheduled booking payment never confirms fleet service. A captured payment moves the booking to `paid_pending_confirmation`; an authorised administrator must review, confirm, and allocate it.
