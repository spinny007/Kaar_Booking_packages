# Kaar Booking Connector

A WordPress plugin that shows the booking form and tour packages of a Joomla site with Kaar Booking. Prices, availability and bookings stay on the Joomla site; visitors continue there.

## Set it up

1. Open **Plugins → Add New Plugin → Upload Plugin**, choose `plg_wordpress_kaar_booking_1.0.0.zip` and activate the plugin. To update, upload the new zip the same way and choose **Replace current with uploaded**.
2. Open **Settings → Kaar Booking** and enter the address of the Joomla site, for example `https://example.com`. The page then says whether that site answers.
3. Put a shortcode on a page:

| Shortcode | What it shows |
|---|---|
| `[kaar_booking_form]` | Trip type, places, date and passengers. The button opens the filled-in booking page. |
| `[kaar_packages limit="6" show_details="1"]` | Packages with prices including tax. `show_details="0"` hides the list of what is included. |

Packages are kept for five minutes, so a price change in Joomla takes that long to appear.

The Joomla site needs Kaar Booking 1.0.0 and the option **Enable mobile API**.

## Test it

`tests/shortcodes.php` checks the plugin in a disposable WordPress against a Joomla test site on the same computer. The first lines of the file explain how to start it.
