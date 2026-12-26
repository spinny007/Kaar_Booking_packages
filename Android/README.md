# Kaar Booking app

One Flutter app for Android with a customer side and a driver side. The server decides on prices, rules and access. The app only shows its answers.

## Run it

You need Flutter 3.50 or newer and the Android SDK.

```text
flutter pub get
flutter run --dart-define=KAAR_API_URL=https://example.com/api/index.php/v1/kaar/
```

In Joomla, enable the plugin **Web Services - Kaar Booking** and the option **Enable mobile API**. Release builds accept only HTTPS addresses. Debug builds also accept HTTP, for a test site.

## Test it

```text
flutter analyze
flutter test
```

`integration_test/journey_test.dart` runs a whole booking on a device against a test site. `Joomla/TEST_PLAN.md` explains how.

`flutter analyze` reports that `package:flutter/material.dart` is moving to its own package. It still works. Change the imports when `material_ui` is ready for your Flutter version.

## Build a release

1. Decide on the application ID. It is `com.kaarbooking.app` in `android/app/build.gradle.kts`, which is only a suggestion. It cannot change after the first upload to Google Play.
2. Create a signing key and `android/key.properties` with `storeFile`, `storePassword`, `keyAlias` and `keyPassword`. Never commit them. Without this file the release is unsigned.
3. Replace the launcher icon, which is still Flutter's.
4. `flutter build appbundle --dart-define=KAAR_API_URL=https://…`

## How it is built

| Folder | What is in it |
|---|---|
| `lib/core/api` | Requests, errors and token renewal |
| `lib/core/auth` | Tokens in Android's secure storage |
| `lib/core/payment` | The Razorpay window behind an interface, so that tests can replace it |
| `lib/core/ui` | Shared widgets, money, times and status texts |
| `lib/features` | One folder per screen group |
| `lib/l10n/app_en.arb` | All texts. Add `app_hi.arb` for Hindi, for example. |

- The app never decides that something is paid. It reports the payment to the server, which checks it with Razorpay. Without a clear answer the customer is asked not to pay again.
- A booking request that gets no answer is sent again with the same `Idempotency-Key`, so it makes one booking.
- The **Driving** tab appears when the server recognises the account as a driver.

Not in the app: push messages, identity papers, live location and an iPhone project.
