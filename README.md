<img src="docs/logo/kaar-booking.svg" alt="" width="88">

# Kaar Booking

Vehicle booking for travel companies: trips with a driver, self-drive and tour packages. Customers ask for a trip, the office sends a price, the customer pays, and the office confirms the trip and assigns a vehicle and driver. A payment never confirms a booking on its own.

| Part | What it is |
|---|---|
| [Joomla](Joomla/) | The booking system: office screens, website pages and the API. Needs Joomla 6. |
| [Android](Android/) | One app for customers and drivers. Set your own site, name, icon and links in one file. |
| [WordPress](WordPress/) | A plugin that shows the booking form and packages on a WordPress site. |

## The office

| Bookings | One booking |
|---|---|
| ![List of bookings with status, payment and next action](docs/screenshots/bookings-desk.png) | ![A booking with its steps, vehicles, drivers and customer](docs/screenshots/booking.png) |

| Calendar | Invoice |
|---|---|
| ![Seven days of trips for each vehicle and driver](docs/screenshots/calendar.png) | ![An invoice with tax and total](docs/screenshots/invoice.png) |

## The website

![Booking form with trip type, places, times and vehicles with prices](docs/screenshots/website-booking.png)

## The app

| Sign in | Bookings | Pay | Book a trip | Help and contact |
|---|---|---|---|---|
| ![Sign in with an emailed code](docs/screenshots/app-sign-in.png) | ![List of bookings](docs/screenshots/app-bookings.png) | ![A booking with its price and a button to pay](docs/screenshots/app-booking.png) | ![Vehicles with prices](docs/screenshots/app-book.png) | ![Account with help and contact links](docs/screenshots/app-account.png) |

The pictures show made-up customers and companies.

## Start here

- [Release notes 1.0.0](Joomla/RELEASE_1.0.0.md), with what to check before you go live
- [User guide](Joomla/USER_GUIDE.md) for the office
- [Build your own app](Android/README.md)
- [API contract](Joomla/API_CONTRACT.md) and [openapi.yaml](Joomla/openapi.yaml)
- [Test plan](Joomla/TEST_PLAN.md)

To build the Joomla package and the WordPress plugin, run `Joomla/verify.ps1` in PowerShell. The ZIP files appear in `Joomla/build`.
