=== ThunderBar Search for WooCommerce ===
Contributors: inwebpro
Tags: search, woocommerce, ai search, product search, instant search
Requires at least: 6.0
Tested up to: 7.2
Requires PHP: 7.4
WC requires at least: 7.0
Stable tag: 1.2.4
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

AI product search for WooCommerce: results as you type, typo tolerance, meaning-based search, image search, inside your own theme.

== Description ==

ThunderBar replaces the default WooCommerce search with instant AI search and shows the results in your theme's own search page, product cards and filters.

* Results from the first letter, typo tolerance and "Did you mean?"
* Words and meaning together: "waterproof hiking shoes under 100"
* Product codes, SKUs and brands
* Search with a photo, voice search
* Add to cart straight from the results
* Revenue and orders from every search term, searches with no results, Google Ads keywords
* Ten languages

Easy to run:

* Connects by itself: no keys to copy when you download the plugin from your ThunderBar dashboard
* No cron jobs: ThunderBar requests your products before each sync
* Appearance and features are set in the ThunderBar dashboard
* Test mode: see ThunderBar on your own store before your visitors do

A ThunderBar account is required (free trial at https://thunderbar.io).

== External services ==

This plugin connects to the ThunderBar service (https://thunderbar.io), operated by INWEBPRO, to provide product search.

* Product data (title, description, price, stock, categories, brand, SKU, image URL, product URL) is read by ThunderBar from a feed URL on your store that is protected by a secret token, so it can be searched.
* When a visitor searches, the search text is sent from the visitor's browser to ThunderBar and the results are returned.
* When an order contains products a visitor found through search, the product IDs, quantities, amounts, the search terms and an anonymous visitor ID are sent to ThunderBar so it can show revenue per search term. No names, emails or addresses are sent. This can be turned off in the plugin settings.
* The plugin sends your store address and feed address to ThunderBar when it connects, and reads your ThunderBar settings.

Terms: https://thunderbar.io/terms.php
Privacy policy: https://thunderbar.io/privacy.php?lang=en

== Installation ==

1. Plugins → Add New → Upload Plugin → choose the zip → Install → Activate.
2. If you downloaded the plugin from your ThunderBar dashboard, it is already connected. Otherwise go to WooCommerce → ThunderBar, enter your store API key and click Save: the plugin connects by itself.
3. The first product sync takes 5–15 minutes. Then type something in your store's search box.

== Frequently Asked Questions ==

= Do I need a cron job? =
No. ThunderBar requests your products from the plugin before each sync.

= Does it change my theme? =
No. Results are shown in your theme's own search page, with its product cards, filters and sorting. If ThunderBar does not respond, the WooCommerce search works as before.

== Changelog ==

= 1.2.4 =
* Security: everything received from ThunderBar is sanitized before it is stored.

= 1.2.3 =
* Security: an extra layer of security for the connection between your store and ThunderBar.

= 1.2.2 =
* The product feed address uses its own random token.
* Requires the WooCommerce plugin (Requires Plugins header).

= 1.2.1 =
* The search script is loaded with wp_enqueue_script.
* Safer database query and WordPress file functions for the product feed.

= 1.2.0 =
* Connects to ThunderBar by itself, no feed address to copy, no cron jobs.
* Add to cart from the search results.
* Orders and revenue from search terms.
* Test mode or live follows the setting in the ThunderBar dashboard.

= 1.1.2 =
* A category picked in the search dropdown shows exactly the products counted for it in the dropdown.

= 1.1.1 =
* A category picked in the search dropdown opens the results of that category.

= 1.1.0 =
* The store search page shows ThunderBar results with the theme's own template, filters and sorting.

= 1.0.2 =
* Brands from more brand plugins and attributes.

= 1.0.0 =
* First release: product feed with variations, categories, brands, EAN; search widget.
