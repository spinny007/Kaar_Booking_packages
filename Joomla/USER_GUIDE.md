# Kaar Booking 1.0 user guide

This guide takes you from an empty installation to a completed trip. Open Kaar Booking from **Components → Kaar Booking**.

A payment never confirms a booking. Someone in the office always confirms it and assigns the vehicle.

## 1. Set it up once

### Options

Open **Bookings → Options**.

| Section | What to set |
|---|---|
| Booking | Currency, business time zone, office email, how long a quote is valid, tax, terms page, with driver or self-drive |
| Payments | Razorpay mode and public key, or your UPI ID, QR image and instructions. **Deposit (%)** asks for a part of the price first. |
| Invoices | Business name, logo, address, GSTIN and numbering. The logo also appears on the office pages. Ask your accountant to confirm the tax rate, numbering and text first. |
| Privacy | Folder for private papers, outside the public website folder |
| API | Switch on only what the mobile app uses |
| Maps | Google Maps key, only needed for live rides |

Razorpay secrets do not belong in Options. Your developer sets `KAAR_RAZORPAY_KEY_SECRET` and `KAAR_RAZORPAY_WEBHOOK_SECRET` on the server. Use Razorpay test mode until one test payment has gone through.

### Permissions

Open **Options → Permissions** and give each group only what it needs. People see only the tabs they may use.

| Group | Main permissions |
|---|---|
| Booking desk | Confirm bookings, allocate vehicles and drivers |
| Fleet manager | Vehicles, drivers, inspections, run the check of all papers |
| Papers officer | Preview and verify papers |
| Customer manager | Approve or suspend customers |

### Plugins and tasks

1. In **System → Plugins**, check that **Web Services - Kaar Booking** and **Task - Kaar Booking** are enabled. **API Authentication - Kaar Booking** is retired and must stay disabled.
2. In **System → Scheduled Tasks**, add **Kaar Booking messages** (every five minutes) and **Kaar Booking compliance expiry** (once a day).

### Try it with sample data

On an empty site a Super User sees **New here? Try it with sample data** on the bookings desk. The records are named `DEMO`. Remove them before you take real bookings.

## 2. Add prices and vehicle types

Open **Packages and prices**.

1. **Vehicle types:** add each class, for example Innova, with its seats and bags. Customers choose from these.
2. **Price plans:** add at least one per vehicle type: rate per km, minimum km per day, driver allowance and tax. The website shows an estimate from it and the quote form starts with it. Without a plan the website says "Price on request".
3. **Packages:** add tours with a fixed price, per person or for the whole vehicle. Write one included item per line.

## 3. Add your fleet

Open **Fleet**.

1. **Companies:** only needed if a vehicle or driver belongs to someone else.
2. **Vehicles:** number plate, type, owner and condition.
3. **Drivers:** name, phone, email, licence number and date of birth. The customer sees the driver's phone number. The driver gets trips by email.
4. **Papers:** select **Add paper**, choose the vehicle or driver, and upload a PDF or photo with its expiry date. Then open it and decide: valid, ask for a new copy, or reject. Never write a full Aadhaar number anywhere. Only the last four characters are kept.
5. **Inspections:** select **Record inspection**. A failed inspection blocks the vehicle until it passes.
6. In **Drivers**, tick the driver and select **Activate**. This works only when the driver's papers are valid.

**Ready for trips** lists what every vehicle and driver still needs. Select an item to go to the place to fix it.

**Papers → Types of paper** sets which papers are needed. Requirements differ by place, so check them with your authority. After a change select **Check all papers now**.

## 4. Take a booking

Requests arrive from the website, the app or by phone. For a call, select **Bookings → New phone booking**.

The bookings desk has four tabs:

| Tab | What is in it |
|---|---|
| Needs you | New requests, paid bookings to confirm, and problems. Soonest departure first. |
| Waiting for customer | A price was sent and is not paid yet |
| Ready and running | Vehicle and driver assigned, or trip under way |
| All | Everything, including finished trips |

Search looks in all tabs. Open a booking and follow the next step:

1. **Set price.** Change the figures and the deposit if needed and select **Send quote**. The customer gets an email with a payment link. If there is no email address, copy **Customer payment link** and send it yourself.
2. **Payment.** Online payments are recorded for you. For UPI or bank, check that the money is in your account, enter the amount and its reference and select **Record payment**. A screenshot is not proof. After a deposit, the booking shows what is still to pay.
3. **Confirm and assign.** Choose a vehicle and driver. The ones you cannot use show why. The customer and driver get an email.
4. **Start trip**, then **Complete trip**. The driver can also do this in the app.
5. **Issue invoice.** Check the customer's name and address first. An invoice cannot be changed.

To swap a vehicle or driver, open **Change vehicle or driver**. To stop a booking, open **Cancel or reject**.

### Refunds

Open the booking, find the payment under **Payments** and open **Refund**.

- **Paid online:** enter the amount and select **Send refund**. Razorpay sends the money back.
- **Paid to the office:** send the money first. Then enter its reference and select **Record refund**.
- Tick **Lower the price too** when the trip becomes cheaper. Without it, the customer has to pay the amount again.

The customer gets an email.

### Warnings

| Warning | What to do |
|---|---|
| Wants to cancel | The customer asks to cancel a paid booking. Cancel it, or agree something else and select **Mark as resolved**. |
| Refund due | Refund the payment on the booking. |
| Paid twice, paid after closing, payment does not match | Check the payment in Razorpay, refund it on the booking if needed, then mark it as resolved. |
| Refund failed | Razorpay could not send the money. Try again, or pay the customer another way and record that. |
| Refund not confirmed | Razorpay did not answer. Select **Check refund**. Do not send another refund. |
| Credit note due | You refunded after the invoice. Your accountant has to issue a credit note, because Kaar Booking does not make them. |
| Papers not valid | A paper of the vehicle or driver expires before the trip ends. Assign another one or renew the paper. |

**Messages** on the booking shows which emails were sent. **Send unsent messages** tries again.

## 5. Plan the week

**Calendar** shows seven days for each vehicle and driver. Trips without a vehicle are in the first row. A double booking is marked in words and in red. Select a trip to open it.

## 6. Customers

Open **Customers** and select a name to see their details, bookings and identity papers. Rejecting or suspending a customer needs a reason. **Identity checks** lists the papers waiting for you.

A paper opens for viewing only and every opening is recorded. There is no download button.

## 7. What customers see

- **Book a vehicle:** trip, vehicle with estimated price, and contact details on one page.
- **Packages:** your published packages with a **Book** link.
- **My bookings:** for signed-in customers. They can pay, print a receipt or invoice, and cancel. An unpaid booking is cancelled at once. If you have their money, you get a request.
- **The Android app:** the same for customers, and **Driving** for drivers. To give a driver access, choose their **Joomla account** in the driver record.
- **The link in each email** opens that booking without an account until 30 days after the trip.

To add these pages, create menu items of type **Kaar Booking**. The modules **Kaar Booking Form** and **Kaar Package Grid** can be placed in any module position. In Metro Page Builder, publish the module first, then add Metro's **Joomla Module** block and choose it by ID.

## 8. Every day

1. Work through **Needs you**.
2. Look at today and tomorrow in **Calendar**.
3. Open **Ready for trips** and renew papers that expire soon.

## 9. When something is wrong

| Problem | What to check |
|---|---|
| A vehicle or driver cannot be assigned | **Fleet → Ready for trips**, then the calendar for another trip at that time |
| The website shows "Price on request" | Add a price plan for that vehicle type |
| No emails arrive | **Messages** on the booking, Joomla's mail settings and the scheduled task |
| A customer cannot see a booking in My bookings | It was made as a guest or by phone. Use the link from the email. |
| The API returns 404 | The **Web Services** plugin and **Enable mobile API** in Options |
| Something was not saved | `administrator/logs/com_kaarbooking.php` |

## 10. Before you go live

- Remove the sample data.
- Use HTTPS and keep backups that you have tried to restore.
- Make one Razorpay test-mode payment and one refund, including their webhooks. Your developer adds the payment and refund events in Razorpay.
- Have your terms, refund rules and handling of identity papers checked for your location.
- Live rides and the driver map are not ready for real use. Leave them switched off.
