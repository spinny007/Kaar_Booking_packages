# Kaar Booking app

One Flutter app for Android with a customer side and a driver side. The server decides on prices, rules and access. The app only shows its answers.

## Make it yours

You need Flutter 3.50 or newer and the Android SDK. In Joomla, enable the plugin **Web Services - Kaar Booking** and the option **Enable mobile API**.

Everything that differs between companies is in `brand/app.json`:

| Setting | What to enter |
|---|---|
| `KAAR_SERVER_URL` | Address of the Joomla site, for example `https://cars.example.in`. For a site in a folder, add the folder. |
| `KAAR_APP_NAME` | Name under the icon, in the app and in the Razorpay window |
| `KAAR_APP_ID` | A name of your own, such as `in.example.cars`. Google Play fixes it with the first upload. |
| `KAAR_ICON` | Your logo for the launcher and the sign-in page: a square PNG of 512 pixels with a transparent background. The folder is relative to `Android/`. |
| `KAAR_COLOR` | Colour behind the icon and for the buttons, such as `#1268E8` |
| `KAAR_HELP_URL`, `KAAR_WEBSITE_URL`, `KAAR_TERMS_URL`, `KAAR_PRIVACY_URL` | Full addresses. Google Play asks for a privacy page. |
| `KAAR_SUPPORT_PHONE`, `KAAR_SUPPORT_WHATSAPP`, `KAAR_SUPPORT_EMAIL` | Numbers with country code, such as `+91 98450 00001` |

Leave a link empty to hide it. The others appear on the sign-in page and in **Account**. Everyone who installs the app can read these values, so never put a password or key in this file.

Then try it on a phone or emulator:

```text
flutter pub get
flutter run --dart-define-from-file=brand/app.json
```

After any change, run the same command again. Without the option the app has no site to talk to.

For a second company, copy the file, for example to `brand/valley.json`, with its own `KAAR_APP_ID`, and use that file name in the commands. Both apps can be on one phone.

## Build a release

1. Create a signing key once, and keep it and its password safe. Without it you cannot update the app later.

   ```text
   keytool -genkeypair -v -keystore android/upload.jks -alias upload -keyalg RSA -keysize 2048 -validity 10000
   ```

2. Create `android/key.properties`. Git ignores both files; never commit them.

   ```text
   storeFile=upload.jks
   storePassword=...
   keyAlias=upload
   keyPassword=...
   ```

3. Raise the version in `pubspec.yaml`. The number after `+` must go up with every upload.
4. Build for Google Play, or a file to install directly:

   ```text
   flutter build appbundle --dart-define-from-file=brand/app.json
   flutter build apk --dart-define-from-file=brand/app.json
   ```

The build stops when the address is missing, is still the example, or does not start with `https`. Without `key.properties` the result is unsigned and phones refuse it.

## Test it

```text
flutter analyze
flutter test
```

`integration_test/journey_test.dart` runs a whole booking on a device against a test site. `Joomla/TEST_PLAN.md` explains how. A debug build also accepts a test site without HTTPS.

`flutter analyze` reports that `package:flutter/material.dart` is moving to its own package. It still works. Change the imports when `material_ui` is ready for your Flutter version.

## How it is built

| Folder | What is in it |
|---|---|
| `brand` | Settings and icon of the company |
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
