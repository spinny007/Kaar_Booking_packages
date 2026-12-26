# Kaar Booking restructure plan

Date: 25 December 2026. Status: approved. Phase 1 is built in 0.10.0 on the branch `restructure/phase-1`; see `RELEASE_0.10.0.md`. Phase 2 is built in 0.11.0 on the branch `restructure/phase-2`; see `RELEASE_0.11.0.md`. Phase 3 is built in 0.12.0 on the branch `restructure/phase-3`; see `RELEASE_0.12.0.md`. Phase 4 is built in 0.13.0 on the branch `restructure/phase-4`; see `RELEASE_0.13.0.md`. Its check on a real Android device is still open; it passed on an emulator. All phases are released together as 1.0.0; see `RELEASE_1.0.0.md`. Based on the 0.9.2 working tree.

UI prototype: https://claude.ai/artifact/AAGhdKHPSZmcswKz9gvdXc (private to its owner until shared)

## Summary

Kaar Booking has a sound database and booking state machine, but no with-driver booking can get from request to completed trip through its own screens. Too many features were started before one flow was finished.

The plan is to keep the schema, state machine and compliance rules, finish one flow end to end, and then move that flow into shared services that the admin, website and API all call. A rewrite is not needed. New feature work stops until phase 1 passes.

## Why it is not usable today

Paths are relative to `src/component/`. Findings come from reading the code unless marked "seen live", which means checked on the local Joomla 6.2.2 site.

### The booking flow stops

| # | Problem | Where | Effect |
|---|---|---|---|
| 1 | Drivers are created as `pending` and nothing makes them `active`; allocation requires `active` | `administrator/src/Controller/DriversController.php:4`, `administrator/src/Domain/Booking/AllocationPolicy.php:71` | No driver can be allocated |
| 2 | Website and API requests are stored with a total of 0, and no action sets a price later | `site/src/Controller/BookingController.php:68`, `api/src/Controller/BookingsController.php:12` | The booking cannot be paid, online or manually |
| 3 | Vehicle types are only created by the demo installer | `administrator/src/Controller/DemoController.php:71` | A real operator cannot add a first vehicle |
| 4 | Online payment only works in the browser session that did a package checkout | `site/src/Controller/BookingController.php:19`, `site/src/Controller/CheckoutController.php:117` | Phone and website-request customers cannot pay online |
| 5 | Notifications are queued but nothing sends them | `administrator/src/Application/Compliance/ComplianceRecalculationService.php:213` | Customers and drivers hear nothing; only login codes are emailed |
| 6 | An allocated vehicle or driver cannot be changed | `administrator/src/Controller/BookingController.php` | A breakdown means cancelling the booking |
| 7 | Vehicles, drivers, companies and packages can be added but not edited | `administrator/src/Controller/` | Any typing mistake is permanent |
| 8 | "Book" on a package opens a form that ignores the package (seen live) | `site/src/View/Booking/HtmlView.php` | The customer's choice is lost |

### API and security

| # | Problem | Effect |
|---|---|---|
| 9 | Responses are sent as `text/html` without `Cache-Control`, `nosniff`, request ID or version headers (seen live). `BaseJsonController` sets headers but closes before sending them | Strict clients fail; private data may be cached |
| 10 | Protected routes depend on Joomla's `core.login.api` permission, which by default only Super Users hold. The site's own permissions were not inspected | Customers are refused. A Super User's emailed code gives a token for every Joomla API route, without password or MFA |
| 11 | No booking list, cancel, quote or idempotency key; `returnAt` is dropped; malformed JSON raises an exception | Clients cannot be completed safely, and a retry can create a duplicate booking |
| 12 | A payment captured after cancellation raises no alert or refund | Money can be held for a cancelled trip unnoticed |
| 13 | A deposit marks the booking fully paid; refunds and invoices exist only as tables | Balances are wrong |
| 14 | Local form times are read as UTC | Checks for a future departure are 5 h 30 min out in India |
| 15 | A vehicle inspection can overwrite the document-based compliance result | A vehicle with expired papers can appear verified |
| 16 | Public booking submission has no captcha or rate limit; four saved options, including the API rate limit and location retention, are never read | Spam risk, and settings that do nothing |

### Code and interface

- Business rules, SQL and HTTP handling share controller methods. Razorpay logic is duplicated between the site and API.
- The admin has 11 menu items organised by database table. The bookings screen puts several forms in every row.
- Bookings never store `customer_id`, so there is no "My bookings" and customer counts stay at 0.
- `verify.ps1` mainly checks that text markers exist in files, so it can pass while the flow is broken. The 31 unit tests pass but none runs a booking end to end.
- The Flutter app has no Android or iOS project folders, and new customers cannot register because it omits the required date of birth.

## Target booking flow

| Step | Operator action | Status after |
|---|---|---|
| Request arrives by website, app or phone | None | `pending_admin_review` |
| Quote | Set the price, then send quote and payment link | `pending_payment` |
| Payment | None online; or record a UPI or bank reference | `paid_pending_confirmation` |
| Assign | Pick a free, compliant vehicle and driver, then confirm | `confirmed`, then `allocated`, in one transaction |
| Trip | Start, or change vehicle or driver with a reason | `in_progress` |
| Complete | Mark complete and send invoice | `completed` |

Payment never confirms a booking. An authorised person still makes that decision, as `AGENTS.md` requires. The existing states stay; the operator just has fewer clicks.

## Interface

### Admin: five areas instead of eleven

| Area | Contains | Replaces |
|---|---|---|
| Bookings (home) | Work queue ordered by departure, booking detail with one next action | Dashboard, Bookings |
| Calendar | Vehicles and drivers by day, conflicts | New |
| Fleet | Vehicles, drivers, companies, papers, inspections | Vehicles, Drivers, Companies, Inspections, Onboarding |
| Customers | Profile, bookings, identity checks | Customers, KYC |
| Packages and prices | Packages, vehicle types, price plans | Packages |

Live trips stays hidden while realtime rides are off. Permissions still apply per action, so someone without the identity-check permission does not see that tab.

Rules for every screen:

- Show one main action, chosen from the booking's status. Put cancel and other rare actions in a menu.
- Use standard Joomla list and edit screens: search, filters, pagination, check-out and form validation.
- Offer only eligible vehicles and drivers, and say why the others are unavailable.
- Take all text from language files. Never show status by colour alone. Meet WCAG 2.2 AA.
- Keep the `.kaar-booking` scope and `--kaar-*` tokens so site templates can restyle it.

### Customer

- Search, vehicle with estimated price, and contact details on one page, with required fields always visible.
- Package links open with the package, price and departure filled in.
- "My bookings" shows status, driver, vehicle, payment, receipt and cancellation.
- A signed, expiring link opens one booking for payment without an account.

## Code structure

Stay with one modular Joomla component. Each action becomes one application service used by every entry point.

```text
administrator/src/
  Domain/          Rules with no Joomla or SQL: BookingStatus, AllocationPolicy, Money, PriceCalculator
  Application/     One class per action: RequestBooking, QuoteBooking, RecordPayment,
                   ConfirmAndAssign, ReassignBooking, CancelBooking, CompleteTrip
  Infrastructure/  Repositories, RazorpayGateway, mail sender, document storage
  Controller/, Model/, View/   Joomla admin delivery
site/src/          Website delivery, calls Application
api/src/           API delivery, calls Application
```

- Controllers check the token and permission, read input, call one service and return a response. They contain no SQL.
- Services own the transaction, `version` check, booking history and queued notification, so none can be forgotten.
- Dependencies come through the service provider instead of static `Factory` calls.
- Move one action at a time and delete the old path in the same change.

### Schema additions

All go in new update files; released files are not edited.

- `operator_id` on core records (required by `AGENTS.md`, missing today), default 1
- Price plans: vehicle type, trip type, per-km rate, minimum km per day, driver allowance, tax rate
- Versioned quotes with line items and an expiry
- Amount paid and balance on bookings
- An access key on each booking, used to sign the customer's link. This replaced stored access tokens: a signed link expires and can be cancelled without another table
- An idempotency key and request hash on each booking. This replaced a separate table of stored responses: the booking and its key are saved together, so a crash between the two cannot create a second booking

## API v1

Keep the base path `/api/index.php/v1/kaar` and the existing routes. The additions below are backward compatible, apart from the error format noted later.

| Method and path | Purpose | Access |
|---|---|---|
| `POST /estimates` | Indicative price per vehicle type | Public, rate limited |
| `POST /bookings` | Create a request; requires `Idempotency-Key` once clients send it | Customer |
| `GET /bookings?status=&cursor=` | List the customer's bookings | Customer |
| `GET /bookings/{reference}` | Booking, quote, payments, assignment | Owner |
| `GET /bookings/{reference}/quote` | Current quote with line items | Owner |
| `POST /bookings/{reference}/cancel` | Cancel, or request cancellation after payment | Owner |
| `POST /payments/razorpay/order`, `/verify`, `/webhook` | Existing payment routes, moved to shared services | Owner; provider signature for the webhook |
| `GET /driver/trips`, `POST /driver/trips/{id}/start`, `/complete` | Scheduled trips | Assigned driver |

Rules:

- **Errors:** `application/problem+json` (RFC 9457) with stable `code`, `requestId` and per-field `errors`. Keep today's `code` and `message` fields through v1 so existing clients continue to work.
- **Money:** integer minor units plus currency. **Time:** ISO 8601 with an offset; reject times without one.
- **Status codes:** 400 malformed, 401 not signed in, 403 not allowed, 404 also for another customer's booking, 409 conflict, 422 invalid fields, 429 with `Retry-After`.
- **Tokens:** valid for Kaar routes only. Refuse one-time-code login for accounts with administrator access. Do not solve finding 10 by granting `core.login.api` to every customer unless this restriction is in place.
- **Contract:** `openapi.yaml` in the repo, with tests that check real responses against it.

## Phases

Each phase ends with a usable release. Move on only when its check passes.

### Phase 0: protect current work

Commit the uncommitted 0.9.x work on a branch and tag it. At the time of writing it is 37 changed tracked files and 27 untracked entries, including migrations 0.8.2 to 0.9.2.

**Check:** a clean checkout builds the same package contents.

### Phase 1: one booking works

1. Vehicle type screens, and edit screens for vehicles, drivers, companies and packages
2. Driver activation, allowed only when papers are valid
3. Quote action and price plans
4. Signed payment link that works for any booking source
5. Notification sender for quote, payment, confirmation, reassignment and cancellation
6. Confirm and assign as one action, plus reassign
7. Fixes for package links, time zones, inspection overwriting and payments captured after cancellation
8. API headers and token restriction

**Check:** on an empty Joomla install without demo data, an automated browser test adds a vehicle type, vehicle and driver, receives a website request, quotes it, pays in Razorpay test mode, assigns, reassigns and completes it. The customer receives each email. A second test does the same for a phone booking paid by UPI.

### Phase 2: new operator and customer screens

Bookings desk, calendar, combined Fleet area, new booking page and "My bookings".

**Check:** the phase 1 tests pass through the new screens; keyboard-only and automated accessibility checks pass; the bookings list is paginated and runs a fixed number of queries.

### Phase 3: complete the API

New routes, idempotency, ownership checks, rate limits, `openapi.yaml` and contract tests.

**Check:** contract tests pass; repeating a request creates one booking; one customer cannot read another's booking; repeated and out-of-order webhooks are safe.

### Phase 4: money and clients

Deposits and balances, refunds, invoices, then the Flutter customer and driver apps and the WordPress connector on the finished API.

**Check:** payments minus refunds match the booking balance; the app completes a booking on a real Android device.

### Parked

Realtime rides, live tracking, seat-by-seat sales and multi-package carts. Keep their tables, hide their screens and routes. They depend on everything above.

## Decisions needed

| Decision | Recommendation | Why |
|---|---|---|
| First product to finish | Car with driver, then packages, then self-drive | Self-drive adds identity checks, deposits and damage handling |
| When customers pay | After the quote, before confirmation | Matches the current state machine and manual review |
| Full payment or deposit | Full payment in phase 1 | Deposits need balances and refunds, which arrive in phase 4 |
| First message channel | Email, then WhatsApp | Joomla already sends email; WhatsApp needs a provider and approved templates |

## Risks

- **Existing data:** test migrations on a copy of a real 0.9.2 database, not only on an empty one.
- **Tax and invoices:** an accountant must confirm rates and invoice format. The 5% in the prototype is sample data.
- **Payment changes:** keep the current Razorpay path until the replacement passes tests for forged, repeated, late and failed events.

## What was checked

Run: 31 PHPUnit tests (all passed), PHP syntax check (clean), read-only requests to the local site. Not run: a full booking or customer login on a live site, Flutter tests, `verify.ps1` and the package build.
