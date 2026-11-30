=== Rutery Delivery for WooCommerce ===
Contributors: rutery
Tags: woocommerce, delivery, shipping, rutery, courier
Requires at least: 6.5
Requires PHP: 8.1
Tested up to: 7.1
Stable tag: 0.1.3
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/old-licenses/gpl-2.0.html

Connect WooCommerce shipping zones to live Rutery delivery quotes and order lifecycle events.

== Description ==

Rutery Delivery for WooCommerce is an integration plugin for stores that use Rutery as their delivery provider.

Development status: this is an early development version and is not yet recommended for production stores. See the plugin README for the current implementation status and known limitations.

== Installation ==

1. Upload the plugin ZIP through Plugins > Add New Plugin > Upload Plugin.
2. Activate Rutery Delivery for WooCommerce.
3. Open WooCommerce > Settings > Rutery.
4. Configure the Rutery API URL, merchant API key and merchant webhook secret.
5. Test the connection and register the webhook subscription.
6. Add Rutery Delivery to the required WooCommerce shipping zones.

== Frequently Asked Questions ==

= Does this plugin calculate delivery prices? =

No. Rutery calculates delivery prices. The plugin displays the amount returned by Rutery.

= Does a quote reserve the final price? =

No. Rutery recalculates the price when the delivery is created. The plugin records a note if the final amount differs from the checkout shipping amount.

= Does it support Checkout Blocks? =

The plugin uses WooCommerce's native server-side shipping-method API, which is listed as supported by the official Cart and Checkout Blocks extensibility documentation. A real Checkout Blocks test is still pending.

= Does it require a paid SaaS service? =

No. The connector uses the Rutery API and WordPress/WooCommerce facilities.

== Changelog ==

= 0.1.3 =
* Align the text domain and install folder with the WordPress.org plugin slug.
* Add nonce verification to settings result notices.
* Fix translator context comments and use literal strings for delivery status labels.
* Add the languages directory referenced by the plugin header.

= 0.1.2 =
* Keep WooCommerce Cash on Delivery orders in Processing after delivery until the store confirms payment collection, while showing Rutery's separate delivered status.

= 0.1.1 =
* Normalize customer phone numbers using the selected WooCommerce shipping or billing country.
* Show Rutery delivery status in the WooCommerce order and add manual status synchronization.

= 0.1.0 =
* Initial development version. Not production-ready.
