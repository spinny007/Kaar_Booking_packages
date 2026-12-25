# Kaar Booking 0.11.0

This release replaces the operator screens and the customer pages. It covers phase 2 of `RESTRUCTURE_PLAN_2026-12-25.md`.

## Before you update

Back up the database and files. Updating from 0.9.x also converts booking times once, so read `RELEASE_0.10.0.md` first.

## After you update

1. Add a menu item of type **Kaar Booking → My bookings** to your site menu. Customers must be signed in to see it.
2. Open **Fleet → Ready for trips** and fix what it lists.
3. Check that your menu items and modules still open the page you expect.

## For the office

- The menu has five areas: **Bookings, Calendar, Fleet, Customers** and **Packages and prices**.
- **Bookings** opens first and shows what needs you, soonest departure at the top. Other tabs show bookings waiting for the customer, ready trips and all bookings. Each row has one next action.
- **Calendar** shows seven days for every vehicle and driver, trips without a vehicle, and double bookings.
- **Fleet** holds vehicles, drivers, companies, papers and inspections. **Ready for trips** says what each vehicle or driver still needs and links to the place to fix it.
- **Customers** have a profile with bookings, identity papers and approval.
- Every list has search, filters and pages. A record that someone is editing is locked for others.
- People see only the tabs their permissions allow.
- Live trips appear only when live rides are switched on.

## For customers

- **One booking page** with trip, vehicle and contact details. Each vehicle shows an estimated price from your price plans, with tax. A vehicle that is too small says so. A vehicle type without a price plan shows "Price on request".
- **Packages** link to the booking page, with the price for the number of people.
- **My bookings** lists a customer's own bookings with status, vehicle, driver and payment. From there they can pay, see a receipt and cancel.
- An unpaid booking is cancelled at once. For a paid one the customer sends a request. The office gets an email and decides, because a refund is involved.
- The signed link in emails still works without an account. It cannot be used to cancel.

## Compatibility

- The menu links for the old dashboard open the bookings desk.
- The API, the mobile app and the WordPress plugin are unchanged.
- The package cart and checkout still work for existing links, but the packages page no longer uses them and they are not offered as new menu items.
- Template overrides of the old administrator lists, the booking form or the packages page must be made again.

## Migration

`0.11.0.sql` adds `checked_out` and `checked_out_time` to vehicle types, companies, vehicles, drivers, packages and price plans, and two indexes to bookings. The installer deletes the old templates. No existing data changes.

## Known limits

- Estimates use the minimum distance of the price plan. They leave out extra distance, tolls and parking.
- Customers find older bookings in My bookings only if they were signed in when they booked. Bookings made as a guest or by phone keep using the link in the email.
- The receipt shows payments. It is not a tax invoice.
- The two website modules and all texts are in English only.
- See `RELEASE_0.10.0.md` for the limits that still apply to payments, refunds and Joomla 5.
