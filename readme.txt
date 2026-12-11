=== Geoto Postcode Check for WooCommerce ===
Contributors: geoto
Tags: postcode, address, netherlands, checkout, autocomplete
Requires at least: 6.6
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Dutch address autocomplete for WooCommerce: postcode + house number in, street and city out, checked against the official BAG register.

== Description ==

Dutch customers know their postcode and house number by heart. With Geoto Postcode Check they type just those, and the checkout fills in the street and city for them, spelled exactly as in the BAG (Basisregistratie Adressen en Gebouwen), the government's register of every address in the Netherlands.

* **Fewer typos, fewer returned parcels.** Street and city always match the official spelling.
* **Faster checkout.** Two fields instead of four.
* **Unknown addresses are refused.** An order with a Dutch address that does not exist is stopped before payment (you can switch this off).
* **Works with both checkouts.** The Cart & Checkout blocks and the classic `[woocommerce_checkout]` shortcode, plus the address forms in My Account.
* **Only for the Netherlands.** For other countries the checkout stays exactly as it is.
* **Never blocks a sale.** If Geoto cannot be reached or your credits run out, customers simply fill in the address themselves and the order goes through.
* **Your API key stays on your server.** The browser talks to your own shop, which asks Geoto; a per-visitor limit stops anyone from using up your credits.
* **HPOS compatible.**

= How it works =

The checkout shows *Postcode*, *House number* and *Addition* first. As soon as postcode and house number are filled in, the plugin looks up the address and fills in *Street* and *City*. When the order is placed it checks the address again on the server and stores the official spelling on the order, so what reaches your packing slip is always right. The house number and addition are also saved separately on the order.

= Pricing =

The plugin is free. Lookups use your Geoto account: the free tier includes 500 lookups per month, which is enough for most small shops. Results are cached for a day, so a customer who changes their mind does not cost you extra lookups. See [geoto.nl/prijzen](https://geoto.nl/prijzen) for larger volumes.

= External service =

This plugin relies on the Geoto API, a third-party service run by Geoto, to look up Dutch addresses. When a customer enters a Dutch postcode and house number at checkout (or in their account), your shop sends that postcode, house number and addition, together with your API key and your shop's URL, from your server to `https://geoto.nl/api/v1/address`. No names, e-mail addresses or other customer data are sent. Nothing is sent until you enter an API key.

* Service: [geoto.nl](https://geoto.nl)
* Terms of use: [geoto.nl/algemene-voorwaarden](https://geoto.nl/algemene-voorwaarden)
* Privacy policy: [geoto.nl/privacybeleid](https://geoto.nl/privacybeleid)

== Installation ==

1. Install and activate the plugin (WooCommerce must be active).
2. Create a free account at [geoto.nl/register](https://geoto.nl/register) and copy your API key.
3. Go to **WooCommerce → Settings → Integration → Geoto Postcode Check**, paste the key and save. The key is checked straight away.

Prefer to keep the key out of the database? Add it to `wp-config.php` instead:

`define( 'GEOTO_API_KEY', 'geo_live_...' );`

To try the plugin without using credits, use a sandbox key (`geo_test_...`): it answers every postcode with a test address.

== Frequently Asked Questions ==

= Which checkout does it support? =

Both: the Cart & Checkout blocks (the default since WooCommerce 8.3) and the classic shortcode checkout.

= What happens when my credits run out? =

Customers can still fill in street and city themselves and the order is accepted. Nothing is ever blocked because of Geoto being unavailable.

= Can customers change the street or city? =

Yes. By default the filled-in fields stay editable. If you turn on *Lock street and city*, they become read-only once the address is found, with an *Edit address manually* link for the rare case it is needed.

= Where is the house number stored? =

The full street line (for example *Kalverstraat 12A*) goes into the normal *Address line 1* field, so invoices, packing slips and shipping plugins keep working. The house number and addition are also stored separately on the order: as `_billing_geoto_house_number` / `_billing_geoto_house_number_suffix` (classic checkout) or as the additional checkout fields `geoto/house-number` and `geoto/house-number-suffix` (block checkout), and the same for shipping.

= Does it work for Belgium? =

Not yet: Geoto covers the Netherlands. For any other country the checkout is unchanged.

= Can I change the lookup limit per visitor? =

Each visitor can do 60 lookups per 10 minutes. Change it with the `geoto_pc_rate_limit` filter.

== Screenshots ==

1. Block checkout: the address is found after entering postcode and house number.
2. Classic checkout with the address filled in.
3. A Dutch address that does not exist.
4. Settings under WooCommerce → Settings → Integration.

== Changelog ==

= 1.0.0 =
* First release: address lookup for the block and classic checkouts and My Account, server-side check when the order is placed, Dutch translation.
