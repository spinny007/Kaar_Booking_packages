# Mobile API security

The initial authentication design was reviewed against the local Rudra Pro School ERP `1.3.55` package. Kaar adopts its sound opaque-session lifecycle while deliberately omitting long-lived Joomla API-token fallback and direct password-table login.

## Token lifecycle

- Email OTP is the customer sign-in factor. OTP lifetime is administrator-controlled from 3–20 minutes (default 10), single-use, attempt-limited, resend-limited, and stored only as a password hash.
- Access tokens are 256-bit random opaque values prefixed `kba_`. TTL is administrator-controlled from 5–60 minutes (default 15).
- Refresh tokens are 384-bit random opaque values prefixed `kbr_`. TTL is administrator-controlled from 1–90 days (default 30).
- The database stores SHA-256 token hashes, never token values. High-entropy random tokens make deterministic lookup hashes appropriate; passwords and OTPs use password hashing.
- Refresh tokens rotate on every use. The previous session row is atomically revoked before a replacement is issued.
- Reuse of a rotated/revoked refresh token revokes every active session in that token family.
- Administrators control the maximum active devices from 1–10 (default 5); oldest active sessions are revoked when the limit is exceeded.
- Logout revokes the current session. Password/account block, security events, and administrator actions should also revoke all user sessions.

## Token scope

- Kaar routes are declared public to Joomla and check the Kaar token in the controller. A Kaar token therefore signs nobody in to other Joomla API routes, and customers need no `core.login.api` permission.
- Accounts that may use the administrator, or manage Kaar Booking, cannot get or keep a Kaar token. An emailed code is weaker than their password and second factor.
- The api-authentication plugin that used to do this work is empty and disabled.

## Customer booking link

- The link holds the booking reference, an expiry and an HMAC-SHA256 signature made with the site secret and a random key stored on the booking. It expires 30 days after the trip.
- Changing the booking's `access_nonce` cancels every link sent for it. Changing Joomla's `secret` cancels all links.
- The page is not cached or indexed, and the link is sent only to the customer.

## Transport and client storage

- Only HTTPS is supported in production. Tokens use `Authorization: Bearer`, never query parameters.
- Flutter stores both tokens in platform secure storage, never SharedPreferences, logs, analytics, crash metadata, notifications, or URLs.
- The access token is attached only to the configured API origin. Redirects to another origin must drop authorization.
- A single refresh operation is shared by concurrent failed requests to avoid refresh races.
- Push tokens are bound to a valid API session and removed/revoked with that session.

## Authorization

Authentication only establishes the Joomla user. Every controller must still enforce role/capability and object ownership. Customer identifiers, driver identifiers, booking ownership, and KYC access are derived from the authenticated identity rather than accepted from request bodies.

Public auth routes return generic OTP responses to reduce email enumeration.

Requests are counted per minute in `#__kaar_rate_limits`: per user when signed in, otherwise per address, and code checks also per email address. The table holds keyed hashes, never addresses. When it cannot be written the request fails, so sign-in is never open without a limit.

Joomla decides the visitor's address. Behind a proxy, switch on **Behind Load Balancer** in Global Configuration, and only then, because the setting trusts a header that visitors could otherwise forge.

## Remaining production work

- Configure the email provider and test deliverability.
- Add session/device list and revoke endpoints.
- Add push-token registration bound to a session.
- Define incident-driven family/user revocation and security-event notifications.
- Run penetration tests for OTP brute force, enumeration, token replay/reuse, route authorization, proxy header handling, and sensitive logging.
## Razorpay India

- Configure the public Key ID in Joomla component Options. Supply `KAAR_RAZORPAY_KEY_SECRET` and `KAAR_RAZORPAY_WEBHOOK_SECRET` through the server environment; neither secret is returned to Flutter or stored in component parameters.
- Order creation is server-side and uses the booking's stored INR amount. Checkout verification signs the stored order ID, then fetches the payment and requires `captured` status with the exact amount and currency.
- The public webhook endpoint is `/api/index.php/v1/kaar/payments/razorpay/webhook`. Configure the same webhook secret in Razorpay and subscribe to `payment.captured`, `refund.created`, `refund.processed` and `refund.failed`. Raw request bytes are authenticated before JSON parsing, event IDs are deduplicated, and raw payloads are not persisted.
- Successful payment moves scheduled work only to `paid_pending_confirmation`; an authorised operator must still confirm it.

## QR and manual payment

- Manual payment is optional and configured in component Options with a public QR image, UPI ID, payee and instructions.
- The QR appears only for a booking in `pending_payment` with a positive administrator-quoted amount.
- A UPI/bank reference is evidence, not proof. Only an authorised booking operator can record manual verification, and the booking remains pending confirmation.

