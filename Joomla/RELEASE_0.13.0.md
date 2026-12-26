# Kaar Booking 0.13.0

This release adds deposits, refunds and invoices, the Android app for customers and drivers, and a new version of the WordPress plugin. It covers phase 4 of `RESTRUCTURE_PLAN_2026-12-25.md`.

## Before you update

Back up the database and files. Updating from 0.9.x also converts booking times once, so read `RELEASE_0.10.0.md` first.

## After you update

1. Open **Options → Payments** and set **Deposit (%)** if you want one. The default, 0, asks for the full price as before.
2. Open **Options → Invoices** and enter your business name and address. **Ask your accountant to confirm the tax rate, numbering and text before you send an invoice.**
3. In Razorpay, add the events `refund.created`, `refund.processed` and `refund.failed` to the webhook. Keep `payment.captured`.

## For the office

- **Deposits.** Each quote can ask for a part of the price. The rest can be paid later, online or to the office. Paying the deposit does not confirm the booking; the office still does that.
- **Payments.** The booking shows what was received, given back and is still to pay. You can record several payments, for example cash for the balance.
- **Refunds.** Refund an online payment from the booking and Razorpay sends the money back. For cash, UPI or bank, send the money first and then record it. **Lower the price too** means that the customer does not have to pay that amount again.
- **A refund without an answer.** When Razorpay does not answer, the booking shows **Refund not confirmed**. Select **Check refund** instead of sending another one.
- **Invoices.** After the trip is completed, issue an invoice. It gets the next number, is saved as it was issued, and never changes.
- A refund made on the Razorpay website also appears on the booking.

A trip can start while money is still open. The booking shows the amount.

## For customers

- They can pay the deposit or everything, and later the balance.
- They see every payment and refund, and can open and print the invoice.
- When any of their money is still with you, cancelling becomes a request to the office.

## Android app

`Android/` holds one app for customers and drivers. Customers sign in with an emailed code, see prices, send a request, pay, cancel and open the invoice. People with a linked driver record also get the **Driving** tab to start and complete trips. Read `Android/README.md` before you build it.

There is no iPhone version, no push message and no upload of identity papers in the app.

## WordPress plugin 0.13.0

- The settings accept the address of the Joomla site and show whether it answers.
- Package prices now include tax. They did not before.
- The form offers all trip types and the number of passengers, and no longer insists on a destination for hourly trips.
- Texts can be translated. When the Joomla site does not answer, WordPress waits half a minute before it asks again.

## API 1.2

- Bookings: `paid`, `balance`, `paymentChoices`, `refunds` and `invoice`. `paymentStatus` can now also be `part_paid`, `part_refunded` or `refunded`.
- `GET /bookings/{reference}/invoice`.
- `POST /payments/razorpay/order` accepts `choice`: `deposit`, `full` or `balance`.
- `GET /packages`: `total` is the price with tax. Packages outside their sale dates are no longer listed; before, they were listed but could not be booked.

## Migration

`0.13.0.sql` adds the sums `deposit_amount`, `amount_paid`, `amount_refunded` and `price_reduction` to bookings, `deposit_amount` to quotes, `price_reduction` to refunds, and the table `#__kaar_invoice_counters`. It fills the sums from the existing payments. Earlier versions did not record refunds, so money that you gave back before this update still shows as received. A booking that was marked as paid without a payment record gets one with the provider `legacy`.

## Known limits

- An invoice shows tax as one amount. It is not split into CGST, SGST and IGST, and there are no credit notes. When you refund after an invoice, the booking shows **Credit note due**.
- Razorpay was tested with a stand-in that follows its documentation. Make a test-mode payment and refund, with their webhooks, before you go live.
- The app was tested on an Android emulator with that stand-in. It still needs a test on a real phone with the real Razorpay window.
- Realtime rides stay switched off.
- See `RELEASE_0.12.0.md`, `RELEASE_0.11.0.md` and `RELEASE_0.10.0.md` for the limits that still apply.
