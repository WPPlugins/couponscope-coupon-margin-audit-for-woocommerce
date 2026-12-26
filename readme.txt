=== CouponScope – Coupon & Margin Audit for WooCommerce ===
Contributors: wpvoid
Tags: woocommerce, coupons, discounts, profit margin, cost of goods
Requires at least: 6.5
Requires Plugins: woocommerce
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.0.12
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Check how WooCommerce coupons affect gross profit and margin. Identify products that sell below cost before you launch a promotion.

== Description ==

CouponScope shows coupon savings, net sales, gross profit and margin for a sample WooCommerce cart. The report flags individual products sold below cost, even when the cart is profitable.

Run an audit from **WooCommerce > CouponScope** without placing an order, changing prices or using up coupons.

= Features =

* **Build a sample cart** with up to 20 products or variations. Search by name or SKU and set quantities.
* **Review coupon rules** including minimum spend, expiry, usage limits and sale item restrictions.
* **Test up to 10 coupons together** or leave the codes blank to check current prices.
* **Calculate gross profit and margin** using WooCommerce Cost of Goods Sold or unit costs entered for the audit.
* **Identify losses by product** with a breakdown of discounts, net sales, costs and profit.

= CouponScope Pro =

* **Compare coupon pairs** automatically across 2–10 selected codes.
* **Schedule daily or weekly audits** for one saved cart per store.
* **Get email alerts** at the site administrator’s address when a pair falls below your minimum margin or net sales reach zero.
* **Review the last 30 scheduled results** to track changes over time.

= How margins are calculated =

Gross profit is net sales after discounts minus product costs. Gross margin is gross profit divided by net sales. Estimates exclude tax, shipping, fees and overhead.

If a product cost is missing, the report leaves total profit and margin blank. At zero net sales, it shows profit when costs are available and leaves margin blank.

= External services =

Freemius handles pricing, checkout and licensing and collects account, site and software details for usage reporting only with your consent ([privacy policy](https://freemius.com/privacy/), [terms](https://freemius.com/terms/)).

== Installation ==

1. Install and activate WooCommerce 9.0 or later.
2. In WordPress, go to **Plugins > Add New Plugin** and search for CouponScope, or upload the plugin ZIP.
3. Install and activate CouponScope. No sign-in is needed for free audits.
4. Open **WooCommerce > CouponScope** as an administrator or shop manager.

== Frequently Asked Questions ==

= Does CouponScope change my checkout or block coupons? =

No. It tests a sample cart in the dashboard. You decide whether to change the actual coupon rules in WooCommerce.

= Can I test more than one coupon at a time? =

Yes. A manual audit supports up to 20 different products or variations and 10 coupon codes. Use each product once and adjust its quantity. A coupon marked for individual use must be tested on its own.

= What does Stackable mean? =

The coupon is not marked for individual use. Other conditions still apply, including product exclusions, minimum spend and expiry. Run an audit with the exact products and codes to check the combination.

= Do I need WooCommerce Cost of Goods Sold? =

No. You can enter a unit cost excluding tax in the sample cart. Leave it blank to use a saved store cost when available. Enter 0 only if the product genuinely has no cost.

= Can I check margins without a coupon? =

Yes. Leave the coupon field empty to see the effect of current catalog prices, including sale prices.

= Why might checkout show a different total? =

The audit does not reproduce live stock checks, shipping charges, customer-specific tax display, fees or pricing rules added by other extensions. Coupons with an email restriction, a per-user usage limit or a custom discount type require a checkout test. If catalog prices and cart totals use different tax settings, test minimum and maximum spends at checkout too. Verify those offers on a staging site before sharing them.

= Who can see the report? =

Users need permission to manage WooCommerce and edit shop coupons. Administrators and shop managers normally have both permissions.

== Screenshots ==

1. See cart totals and find the product selling below cost, even when the full cart still earns a profit.
2. Build a sample cart with products, quantities, unit costs and the coupon codes you want to test.
3. Review published coupons for minimum spends, stacking rules, sale eligibility and expired offers.
4. Compare the same cart with fewer discounts to see how much gross margin you recover.

== Changelog ==

= 1.0.12 =
* Choose a product right away or search by name or SKU. Check discounts in two steps on a wider dashboard.

= 1.0.8 =
* Reduce the wait after activation on slow connections.
* Open free audits even if the plugin folder was renamed.
* Keep CouponScope styles on its own screens.

= 1.0.7 =
* WordPress now checks that WooCommerce is active before you activate CouponScope.
* Improve product permission checks and reject invalid cart entries.
* Match WooCommerce rounding when applying coupons in sequence.
* Fix switching between Free and Pro with WP-CLI.

= 1.0.5 =
* Activate CouponScope without an internet connection.
* Show a clear notice when WooCommerce is missing or out of date.

= 1.0.3 =
* Declare compatibility with WooCommerce High-Performance Order Storage.

= 1.0.2 =
* Add the CouponScope icon to the dashboard and Freemius screens.
* Expand the setup guide, coupon example and screenshot descriptions.

= 1.0.1 =
* Match the Pro installation directory to the Freemius download.

= 1.0.0 =
* Initial release with coupon review, sample cart testing and line-by-line margin estimates.
