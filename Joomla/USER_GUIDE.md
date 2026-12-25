# Kaar Booking 0.10 Operator Guide

> After installation or document-policy changes, open **Kaar Booking → Dashboard** and select **Recalculate compliance**. This evaluates required driver and vehicle documents, queues configured expiry reminders, and flags future bookings that need reassignment. It does not cancel bookings automatically.

This guide explains how to turn a new, empty Kaar Booking installation into a working scheduled-booking system. Joomla is the system of record. Scheduled vehicle and tour bookings always require manual administrator review and confirmation, even when payment succeeds.

## 1. Why the dashboard is empty

Immediately after installation, the dashboard correctly shows zero values. Kaar Booking does not silently install fake customers, identity documents, drivers, vehicles, payments, or bookings.

On a completely empty installation, a Super User sees **Start with fictional demo data** on the dashboard. Select the acknowledgement and choose **Install demo data** to add clearly labelled training records. The installer is protected by Joomla's request token, requires `core.admin`, records an audit event, and refuses to run after any organisation, driver, vehicle, customer, package, or booking exists. It does not create Joomla accounts, KYC originals, real payment transactions, or usable document files.

All generated records begin with `DEMO` or use the reserved `example.invalid` email domain. Remove or replace them before production. Because the demo driver deliberately has no login account and incomplete documents, **Onboarding** still demonstrates the blockers an operator must resolve rather than falsely presenting the driver as production-ready.

The dashboard begins showing information after you add, in this order:

1. system configuration and permissions;
2. an organisation, if the fleet is owned by a company, agency, or union;
3. drivers and their Joomla/mobile accounts;
4. vehicle types, price plans and vehicles;
5. required driver and vehicle documents;
6. a passed vehicle inspection;
7. a valid driver–vehicle assignment;
8. packages and/or customer booking requests.

For safe testing, use clearly fictional names and non-government sample document numbers. Never put real KYC files or production payment credentials in a development site.

An article-ready HTML edition of this guide is provided in `USER_GUIDE_ARTICLE.html`. In a Joomla article, switch the editor to HTML/source mode and paste the contents inside the `<article>` element. Joomla may remove the outer `<article>` element; the headings, tables, lists and links remain valid.

## 2. First-time setup checklist

### Step 1 — Configure component options

Open **Components → Kaar Booking → Options**.

Review these sections:

| Section | What to configure |
|---|---|
| Booking | Currency, maximum advance days, business time zone, office email, quote validity, tax, terms URL, with-driver and self-drive availability |
| Payments | Razorpay test/live mode and public key ID; or manual UPI/QR payment instructions |
| Maps | Google Maps browser key and how soon a driver location becomes stale |
| Privacy | Private document storage location, KYC preview duration, and verified-original deletion policy |
| API | Master API control, OTP login, booking/KYC/realtime capabilities, rate limits, token TTLs, maximum devices, location sync and retention |

Keep Razorpay secret and webhook secret outside Joomla component parameters, using the deployment's protected secret configuration.

Use Razorpay **test mode** until webhook verification and refund handling have been tested end to end. A payment marked successful does not confirm a scheduled booking.

### Step 2 — Configure Joomla permissions

Open **System → Global Configuration → Kaar Booking → Permissions** and grant only the capabilities each group needs.

Recommended operational groups:

| Group | Main permissions |
|---|---|
| Fleet administrator | Drivers, vehicles, organisations, assignments |
| Compliance officer | Submit, preview, verify, reject documents; inspect vehicles |
| Booking operator | Create phone bookings and manage booking states |
| Finance operator | Review payments and permitted refunds |
| Dispatcher | Live operations and allocation |
| Marketing manager | Packages, module content, promotions and app content |

Do not make every operator a Super User. KYC preview and KYC verification should be separate permissions where staffing allows.

### Step 3 — Confirm required plugins

Open **System → Manage → Plugins** and search for `Kaar Booking`.

These should be enabled:

- **Web Services - Kaar Booking**;
- **Task - Kaar Booking**.

The package enables them automatically. **API Authentication - Kaar Booking** is retired and must stay disabled.

Then open **System → Manage → Scheduled Tasks** and add **Kaar Booking messages** (every five minutes) and **Kaar Booking compliance expiry** (once a day).

 Individual API capabilities can still be disabled in component Options.

## 3. Understanding the Control Centre

Open **Components → Kaar Booking → Dashboard**.

The Control Centre links to the major workspaces:

| Workspace | Purpose |
|---|---|
| Bookings | Phone, website and app requests; payment and manual status actions |
| Customers | Customer profile, location, approval and KYC status filters |
| Onboarding | Ordered driver and vehicle readiness workflow |
| Drivers | Driver profile, account link, licence, photograph and availability |
| Vehicles | Vehicle identity, ownership, class, image, condition and compliance |
| Inspections | Manual physical vehicle inspections and due dates |
| Compliance | Document types, submission, expiry and manual verification |
| Organisations | Operator, touring company, travel agency and union records |
| Packages | Tour, seat, full-vehicle, wedding and event products |
| Live operations | Authenticated online drivers, active rides and latest locations |

The cards are operational summaries, not sample data. Zero means no matching records exist yet.

## 4. Driver and vehicle onboarding workflow

Use **Onboarding** as the source of truth for readiness. Complete the stages in sequence.

### Stage 1 — Organisation

If a driver or vehicle belongs to a touring company, travel agency, union, LLC, private company, or other operator:

1. Open **Organisations**.
2. Add its name, organisation type, owner, registration number, address, and logo.
3. Use `Independent/operator` only when there is no external organisation.

### Stage 2 — Driver account and profile

1. Create the user's Joomla account if app/site login is required.
2. Open **Drivers**.
3. Add the driver and link the Joomla account.
4. Select the organisation or independent/operator ownership.
5. Enter date of birth. A driver younger than 18 cannot be onboarded.
6. Enter the phone and email. The customer sees the phone number and the driver gets trips by email.
7. Enter the driving licence number and, if you have one, a photograph.
8. After the documents are verified, select **Activate** in the driver list. A driver who is not active cannot be assigned.

Licence numbers are masked in normal lists. Do not place full identifiers in notes or logs.

### Stage 3 — Driver documents

Open **Compliance** and submit the configured mandatory driver documents. Initial types include:

- driving licence;
- address proof;
- Aadhaar or another approved government identity proof;
- police verification.

For Aadhaar, the normal form stores only the final four characters as the visible reference. Never type a full Aadhaar number into notes or a reference field.

An authorised manager previews each private file, confirms dates and identity, then approves, rejects, or asks for resubmission. OCR, when added, is assistance only and never replaces human approval.

### Stage 4 — Vehicle profile

1. Open **Vehicle Types** and add the class, for example Innova, with its number of seats. Do this once per class.
2. Open **Vehicles** and add registration, vehicle type, owner, make, model, year, condition and odometer.
3. Upload a vehicle image if you have one.
4. Keep a maintenance-required vehicle out of active allocation.

### Stage 5 — Vehicle documents

Submit and manually review the configured requirements. Initial vehicle types include:

- registration certificate (RC);
- commercial/tourist/PSV permit where applicable;
- commercial insurance;
- fitness certificate;
- Pollution Under Control certificate (PUC).

Each replacement creates a new version and supersedes the older evidence. Expired mandatory documents block new allocation. The system flags future operational work for review; it does not silently cancel customer bookings.

### Stage 6 — Physical inspection

1. Open **Inspections**.
2. Select the vehicle and, if relevant, the driver.
3. Record date, odometer, identity, roadworthiness, safety and cleanliness checks.
4. Select passed, conditional, or failed.
5. Enter a next-due date and useful non-sensitive notes.

Only a current passed inspection satisfies the onboarding gate.

### Stage 7 — Driver–vehicle assignment

Return to **Onboarding** and assign an eligible vehicle to the driver.

The server refuses the assignment when:

- the driver has no linked account or licence;
- mandatory driver documents are not verified;
- the vehicle is inactive or non-compliant;
- mandatory vehicle documents are invalid;
- there is no current passed inspection.

A successful assignment ends conflicting active assignments and records the administrator action in the audit log.

## 5. Tour and holiday packages

Open **Packages** and add:

- title and summary;
- duration in days and nights;
- whole-vehicle, per-seat, or wedding/event mode;
- eligible vehicle type and capacity;
- base price and currency;
- description and one structured inclusion per line;
- two to four suitable images;
- publication state.

The package module may hide detailed inclusions, but the **Book** action remains visible whenever the package is bookable.

## 6. Website modules and Metro Page Builder

Kaar Booking installs two site modules:

- **Kaar Booking Form** for future vehicle requests;
- **Kaar Package Grid** for tours and packages.

To publish normally:

1. Open **Content → Site Modules**.
2. Open the Kaar module.
3. Select a template position, menu assignment, alignment and module options.
4. Publish it and verify it on the website.

To use Metro Page Builder 2.41.5:

1. Publish the Joomla module first.
2. Add Metro's built-in **Joomla Module** block.
3. Select the module by ID. Module titles are editable and are not reliable identifiers.
4. Verify on the frontend. Metro's administrator editor may show only a diagnostic instead of the live module.

Do not modify Metro, the Joomla template, or Joomla core files. Kaar modules are designed to work inside narrow Metro columns and outside Metro.

## 7. Customer and scheduled booking flow

Customers can submit future-dated vehicle or package requests from the website or Flutter app. Administrators can also record a booking received by phone.

### Phone booking

1. Open **Bookings**.
2. Use **Take booking by phone**.
3. Record the customer, contact, travel date and time, service type, route and passengers.
4. Add short call notes without identity or payment data.
5. The booking opens so you can set the price.

### Handling a booking

Open a booking from the list. The screen shows the next step.

1. **Set price.** The form is filled in from the matching price plan. Change it as needed and select **Send quote**. The customer gets an email with a payment link. For a customer without email, copy **Customer payment link** and send it another way.
2. **Payment.** Online payments are recorded automatically. For UPI or bank, check the money in your account, enter its reference and select **Record full payment**.
3. **Confirm and assign.** Choose a vehicle and driver. Those that cannot be used show the reason. The customer and driver are emailed.
4. **Start trip**, then **Complete trip**.

To swap a vehicle or driver, use **Change vehicle or driver** and give a reason. To cancel, use **Cancel or reject**. If the customer had paid, the booking is marked **Refund due**: make the refund in Razorpay or your bank, then select **Mark as resolved** and note what you did.

The message list shows which emails were sent. **Send unsent messages** tries again.

### Required scheduled-booking lifecycle

Typical flow:

`pending_admin_review → pending_payment → paid_pending_confirmation → confirmed → allocated → in_progress → completed`

Possible alternatives include rejected, cancelled, expired, no-show and refunded.

Important rules:

- Website/app search results are indicative, not a promise of a particular vehicle.
- Payment redirect success is not proof of payment.
- Razorpay signatures/webhooks and amount/currency must verify server-side.
- Captured payment moves a scheduled booking to **paid pending confirmation**.
- Only an authorised administrator confirms and allocates a scheduled booking.
- Recheck availability and compliance at quote acceptance, allocation and dispatch.

## 8. Manual QR and UPI payment

In **Options → Payments**:

1. enable manual payment;
2. enter the payee and UPI ID;
3. select the QR image URL;
4. provide clear payment instructions.

When a customer pays manually, a finance-authorised operator records and verifies the bank/UPI reference. Do not mark a payment paid from a screenshot alone; reconcile it against the actual payment account.

## 9. Customers and KYC

Use **Customers** to filter by:

- name or email;
- country, state or city;
- KYC state;
- approval state.

Customer KYC sequence:

`not started → email OTP pending → email verified → proof uploaded → under review → verified`

The package exposes no administrator download button or download route for customer KYC originals. Authorised review uses a short-lived, audited, inline no-store preview. This cannot prevent a reviewer from taking a screenshot, so least privilege and staff policy remain necessary.

If deletion is permitted after verification, the customer can request removal of the original and active derivatives while the minimal verification/audit record is retained according to policy.

## 10. Live drivers and map

The live map remains empty until all of the following are true:

- realtime API capability is enabled;
- a driver has a linked account and authenticates in driver mode;
- the driver goes online;
- the app sends valid location updates;
- the administrator configured a restricted Google Maps browser key.

Set **Driver location interval** in component Options. A value such as 120 seconds means the online driver app should submit a pin approximately every two minutes. The UI marks old reports as stale according to the configured stale threshold.

Use a dedicated realtime/dispatch service before production ride-hailing volume. Joomla remains the control plane.

## 11. API and Flutter checks

The API base is:

`https://your-site.example/api/index.php/v1/kaar/`

For the local test installation:

`http://localhost/joomla/api/index.php/v1/kaar/`

Check discovery:

`GET v1/kaar/system`

A healthy response reports `status: ok`, enabled capabilities, API version and request ID. Do not expose production tokens, KYC content, payment secrets, or precise location trails in support screenshots.

Token and OTP lifetimes are configured in **Options → API**. Keep them within the allowed server bounds. The Flutter app must store tokens only in secure platform storage, request driver-only location permissions only for driver workflows, and fetch authorised current data after a notification is opened.

## 12. Daily operating routine

At the start of each shift:

1. Review the dashboard's manual action queue.
2. Review paid bookings awaiting confirmation.
3. Check confirmed bookings without allocation.
4. Review missing, rejected, expired and soon-expiring documents.
5. Review inspections due soon.
6. Check online drivers and stale locations.
7. Check failed notifications and payment/webhook issues.

Before dispatch:

1. confirm the booking and passenger/trip details;
2. revalidate payment state;
3. revalidate vehicle and driver compliance;
4. confirm a current passed inspection;
5. check overlapping allocations and availability;
6. allocate the driver and vehicle;
7. record the actor, reason and customer communication.

## 13. Troubleshooting

### Dashboard shows all zeros

This normally means no operational records exist. A Super User can use **Install demo data** while the operational database is completely empty, or follow sections 2–5 to create the first organisation, driver, vehicle, documents, inspection, assignment and package/booking.

### API returns 404

Check that **Web Services - Kaar Booking** is enabled and that **Enable API** is on in component Options. Test `v1/kaar/system` before authenticated endpoints.

### Driver cannot be assigned

Open **Onboarding** and read the first blocker. Complete the driver account/licence, driver documents, vehicle documents and current passed inspection in order.

### Vehicle disappears from eligibility

Check operational status, mandatory document expiry, inspection due date, service mode, capacity and conflicting bookings/assignments.

### Live map is empty

Check the driver login, online state, realtime API option, mobile location permission, sync requests, stale threshold and Maps browser key restrictions.

### Module appears empty in Metro editor

Verify it on a live frontend page. Metro 2.41.5 does not render site modules fully inside its administrator editor.

## 14. Production readiness warning

Before production, complete jurisdiction-specific legal review, configure private storage and malware scanning, use production HTTPS, restrict map/payment keys, validate notification providers, test backup restoration, test Razorpay forged/duplicate/reordered webhooks, test concurrent allocation, and run the Joomla 6 compatibility suite. Joomla 5 support should be verified separately if it will be deployed.

