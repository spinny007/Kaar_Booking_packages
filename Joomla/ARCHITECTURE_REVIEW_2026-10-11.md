# Kaar Booking architecture and product review

Date: 2026-10-11  
Scope reviewed: Joomla component/package, API and authentication plugins, website modules and checkout, Flutter application skeleton, WordPress connector, packaging and automated checks.

## Executive assessment

Kaar Booking has progressed beyond a package skeleton: it contains fleet, driver, organisation, inspection, document/KYC, customer, booking, package, payment, API, module, Flutter, and WordPress surfaces. The intended scheduled-booking boundary is correctly documented: payment records interest and funds but an authorised operator still confirms and allocates every scheduled booking.

It is not yet defensible to call the product production-complete or immune from unknown vulnerabilities. No engineering process can promise zero-day immunity. Production release requires a real Joomla 6 integration environment, supported Joomla 5 matrix run, database concurrency tests, malware-scanning/storage providers, provider credentials in staging, an independent penetration test, legal/compliance decisions, and operating procedures.

## Review scorecard

| Area | Current assessment | Release gate |
|---|---|---|
| Product boundary | Good | Keep realtime dispatch isolated from scheduled booking |
| Joomla packaging | Promising, static checks pass | Fresh install and upgrades on Joomla 6 and latest Joomla 5 |
| Fleet/compliance admin | Functional first pass | CRUD integration, object ACL and expiry/allocation tests |
| Customer/driver KYC | Security-oriented first pass | Scanner adapter, retention policy, preview and deletion E2E tests |
| Booking/checkout | Functional first pass | Extract domain/application services; concurrency and state-machine tests |
| Razorpay/manual payment | Implemented first pass | Staging capture/refund/webhook replay and outage recovery tests |
| Website modules/Metro | Correct integration strategy | Frontend matrix in narrow/repeated/RTL/zoom configurations |
| Flutter | Role-aware foundation | Complete journeys, secure device storage, push and permission tests |
| WordPress | API connector foundation | Contract/version, caching, CSRF and disconnected-state tests |
| Accessibility/localisation | Partial | Remove remaining hard-coded UI text and execute WCAG test matrix |

## Findings and actions

### Critical and high priority

1. Razorpay webhook retries previously treated every duplicate insert as successfully processed. A provider retry after a transient processing failure could therefore be lost. Processing now distinguishes processed duplicates, retryable failed/received events, concurrent claims, payload-ID conflicts, and amount/currency/order mismatches.
2. Customer KYC uploads accepted an arbitrary document-type code. Upload now requires an enabled customer document type and an adult customer profile.
3. KYC original deletion lacked an append-only audit record and could leave database and storage state inconsistent. Deletion now quarantines the file, commits the minimal record plus audit event transactionally, restores on database failure, and removes the quarantined original after commit.
4. Razorpay checkout logic was executable inline in a template. It is now isolated in a component asset and receives data through Joomla script options, improving CSP compatibility and reviewability.
5. Public package/configuration reads were registered as authenticated routes while the WordPress connector expected a public catalogue. Safe catalogue endpoints are now explicitly public; mutation and personal endpoints remain authenticated.

### Architecture debt

- Several controllers still combine validation, pricing, persistence and transition logic. Move these into injected application services backed by domain value objects and repositories. Start with checkout, booking transitions, compliance evaluation and payment completion.
- Some administrator screens use bespoke single-template CRUD rather than Joomla list/edit models, forms, filters and toolbar conventions. This increases validation and accessibility risk. Migrate incrementally without changing released database history.
- Location ingest must remain disabled until a bounded realtime service, retention policy, consent/permission UX, rate limits and operational monitoring are deployed. A configurable two-minute pin interval is a client hint; server-side throttling and stale-location semantics remain authoritative.
- Configuration should separate public mobile configuration from secret/provider configuration by contract, with tests ensuring credentials can never enter public API responses.

## UX review

The administrator navigation now covers the expected operational entities, but labels should consistently distinguish **Vehicle list** from **Vehicle inspections**. Every list needs search, state, compliance, organisation, type, geography and date filters appropriate to that entity, plus an empty state with a primary action. Booking operators need one queue that clearly exposes payment state, manual-confirmation state, allocation state and the next required action.

The customer journey should use a single vocabulary: search or select package, review cart, enter passenger and billing data, submit payment/manual proof where enabled, then display **Paid — awaiting operator confirmation** rather than “confirmed.” Driver and customer role switching in Flutter must never be only a visual switch; the server authorises each action.

Metro Page Builder compatibility should remain module-based. Modules must be verified on the live frontend because Metro 2.41.5 deliberately shows a diagnostic rather than rendering site modules in its editor. Kaar styles remain scoped below `.kaar-booking` and must not target Metro internals.

## Target architecture

The correct near-term shape is a Joomla modular monolith:

1. Domain: money, date range, capacity, compliance, booking/payment state machines.
2. Application: quote, booking, allocation, KYC review/deletion, payment and notification use cases.
3. Infrastructure: Joomla database repositories and adapters for Razorpay, private storage, malware scan, OCR, maps, mail and push.
4. Delivery: administrator/site controllers, modules and versioned API controllers containing only boundary validation and response mapping.
5. Clients: Flutter and WordPress consume server-authoritative contracts and never reproduce pricing, compliance or allocation rules.

## Remaining production gates

- Fresh install and sequential upgrade tests against MySQL/MariaDB on Joomla 6; repeat supported runtime checks on latest Joomla 5.
- Transactional inventory holds and overlapping allocation tests under concurrent requests.
- Full booking/payment/refund state machine, including forged, duplicate, reordered and retried webhooks.
- Private object storage, malware scanning, derivative cleanup and backup-retention implementation.
- OTP limits by account, destination, IP and device signal, plus mail-delivery integration.
- All administrator object-level ACL tests and sensitive-field masking/log review.
- Complete localisation pass, keyboard/focus, RTL, 200%/400% zoom and narrow Metro column tests.
- Staging Razorpay and manual-payment reconciliation; never treat QR/manual payment as verified automatically.
- Flutter secure token storage, refresh/revocation, notification routing, background-location consent and deletion tests.
- Independent threat model, dependency/SBOM scan, penetration test, restore drill and incident-response runbook.

## Release decision

This build is suitable as an engineering preview after its automated checks pass. It is not approved for production transport operations or collection of real KYC documents until the production gates above have evidence and accountable sign-off.
