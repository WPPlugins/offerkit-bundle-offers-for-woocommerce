=== OfferKit - Product Bundle Offers for WooCommerce ===
Contributors: wpvoid, freemius
Tags: woocommerce, product bundles, discounts
Requires at least: 6.5
Tested up to: 7.2
Requires PHP: 7.4
WC requires at least: 8.0
WC tested up to: 11.3
Requires Plugins: woocommerce
Stable tag: 1.0.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Create fixed WooCommerce product bundles with configurable quantities, discounts, polished storefront displays, and reliable cart handling.

== Description ==

OfferKit lets you package products into fixed kits that sell as a single offer, with a storefront form shoppers can configure and parent/child lines that stay accurate through cart, checkout, and orders.

= Free features =

* **Fixed product bundles** Package products into a kit that sells as one offer with a clear discount.
* **Guided offer wizard** Create and publish kits step by step, with a live storefront preview.
* **Product-page storefront UI** Shoppers configure and buy the kit on the product page.
* **Quantities and variations** Let customers adjust quantities and choose variations where you allow it.
* **Cart, checkout, and order integrity** Keep parent and child lines accurate from cart through to the order.
* **Style presets** Apply basic storefront colours, presets, and per-offer styling.
* **JSON import / export** Back up and restore bundle configuration as JSON.
* **Overview tools** Local order and revenue counters, diagnostics, and privacy policy suggestions.

= Pro features =

You can try OfferKit Pro as a separate download for seven days. The free plugin has no time limit.

* ⭐ **Volume / quantity discounts** Offer tiered “buy more, save more” pricing on your kits.
* ⭐ **Complementary product offers** Suggest companion products on a host product page.
* ⭐ **Gift with purchase** Attach a free or discounted gift when customers buy a product.
* ⭐ **Dynamic campaigns** Run conditional product-page campaigns with targeting rules.
* ⭐ **Offer scheduling** Show offers only between start and end dates you choose.
* ⭐ **Shortcodes and blocks** Place offers with the OfferKit shortcode or Gutenberg block.
* ⭐ **Analytics dashboard** Track offer performance beyond the free Overview counters.
* ⭐ **CSV bulk import / export** Move configurations in bulk with CSV (JSON remains free).

== Installation ==

1. Upload the `offerkit-bundle-offers-for-woocommerce` folder to `/wp-content/plugins/`, or install from Plugins → Add New.
2. Activate the plugin through the Plugins screen.
3. Ensure WooCommerce is installed and active.
4. Go to WooCommerce → Product Bundles and use **Create offer** to build your first kit.

== Frequently Asked Questions ==

= Does OfferKit require WooCommerce? =

Yes. OfferKit is a WooCommerce extension and will not run without it.

= How do I create a bundle? =

Go to WooCommerce → Product Bundles, then open **Create offer**. The wizard walks you through naming the kit, choosing products, and publishing it.

= Can customers choose quantities or variations? =

Yes, when you allow it in the bundle settings. Shoppers can adjust quantities and pick variations on the product page before adding the kit to the cart.

= Does inventory update for the items inside a kit? =

Yes. When a kit is purchased, OfferKit keeps parent and child order lines linked so stock for the included products can be handled correctly.

== External services ==

You can use the free plugin without a Freemius account. If you opt in to usage reporting, Freemius receives your email address, site URL, software versions and activation events. Freemius also handles Pro trials, billing and licenses. See its [privacy policy](https://freemius.com/privacy/) and [terms](https://freemius.com/terms/).

== Development source ==

Human-readable JavaScript and SCSS source is included in `resources/`. The build configuration and dependency manifests are included in `webpack.config.js`, `package.json`, and `package-lock.json`.

1. Install Node.js 18 or newer.
2. Run `npm install`.
3. Run `npm run build:assets`.

Third-party source packages and their versions are declared in `package.json` and locked in `package-lock.json`.

== Screenshots ==

1. Overview dashboard with bundle orders, add-to-cart activity, revenue, and offer management.
2. Offer group appearance settings with style presets, custom colours, and a live preview.
3. Guided offer editor for choosing an offer type, naming the offer, and previewing the storefront widget.
4. WordPress dashboard widget with bundle revenue, orders, add-to-cart activity, and recent sales performance.

== Changelog ==

= 1.0.1 =
* Added a free 7-day Pro trial.
* Updated Freemius to fix security issues.

= 1.0.0 =
* First release.

== Upgrade Notice ==

= 1.0.1 =
Includes security fixes and a free 7-day Pro trial.

= 1.0.0 =
First release.
