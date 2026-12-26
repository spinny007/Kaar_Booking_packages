# Kaar Booking 1.0.0

This is version 0.13.0 with one version number for the Joomla package, the WordPress plugin and the app, and with an app that you can build for your own site and name. Read `RELEASE_0.13.0.md` for deposits, refunds, invoices and the app itself.

## Before you update

Back up the database and files. Updating from 0.13.0 does not change the database. Updating from an older version runs the steps in between, so read the release notes since your version.

## Your own app

All settings are in `Android/brand/app.json`: address of the Joomla site, app name, app ID, icon, colour, and links for help, website, terms, privacy, phone, WhatsApp and email. Change the file and build again. `Android/README.md` explains each step.

- The sign-in page and the **Account** tab show the links that you fill in.
- The Razorpay window shows your app name.
- A release build stops when the address is missing, is still the example, or does not use HTTPS.

The setting `KAAR_API_URL` is now `KAAR_SERVER_URL`. The address of the site is enough.

## Logo

- The office pages show the Kaar Booking logo beside the tabs. Choose your own under **Options > Invoices > Logo**. It then also appears on invoices.
- The app shows the picture of `KAAR_ICON` in the launcher and on the sign-in page.
- The logo files are in `docs/logo`.

## Before you go live

Version 1.0.0 is complete for scheduled bookings, but these checks need you:

1. Make a Razorpay test-mode payment and refund, including the webhook events. The automatic tests use a stand-in.
2. Run the app once on a real phone with the real Razorpay window. It was tested on an Android emulator.
3. Ask your accountant to confirm the tax rate, the numbering and the text of the invoices.

The limits in `RELEASE_0.13.0.md` still apply.
