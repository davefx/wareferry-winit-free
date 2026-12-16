=== Wareferry for WINIT ===
Contributors: davefx
Tags: woocommerce, fulfillment, winit, warehouse, tracking
Requires at least: 7.0
Tested up to: 7.2
Requires PHP: 7.4
WC requires at least: 10.0
WC tested up to: 11.3
Stable tag: 0.1.10
License: GPLv3 or later
License URI: https://www.gnu.org/licenses/gpl-3.0.html

Send WooCommerce orders to your WINIT overseas warehouse, keep your stock in sync and track every parcel, without giving WINIT access to your store.

== Description ==

Wareferry connects your WooCommerce store with your WINIT (万邑通) overseas warehouse, using your own WINIT seller account and developer app. Your stock sits in the WINIT warehouse; the plugin sends each order there as an outbound order, and WINIT picks, packs and ships it.

I built it because most fulfilment connectors work the other way round: they ask for your WooCommerce API keys and then read your whole store. Wareferry pushes each order to the warehouse with only the fields needed to ship it. WINIT never gets credentials to your store.

**Heads-up:** the plugin is written against WINIT's official API documentation and checked against WINIT's public sandbox, but it has not been run against a live seller account yet. On development sites it uses a simulated warehouse automatically.

= Free version =

No order limits, no trial period.

* Your own WINIT credentials (seller account, token and developer app), sandbox or production, with a connection test.
* Your warehouse and delivery method, chosen from the lists WINIT gives for your account.
* A "Fulfilled by" selector on products and variations, and an optional SKU override for WINIT.
* Send an order from the order screen; WINIT's answer is checked in the background.
* WINIT order numbers and carrier tracking on the order (also when WINIT splits it), tracking history on demand, and voiding while WINIT still allows it.
* Tracking number and link in the customer emails and in My Account, and for Advanced Shipment Tracking or WooCommerce Shipment Tracking if you use them.
* A "Fulfilled by" column and filter on the products list, and "Fulfilled by" in bulk edit.
* Masked request log (no personal data or secrets) for troubleshooting, and a section in WooCommerce → Status.

= Several fulfillers in one store =

Wareferry is a family of plugins, one per fulfiller (WINIT, JD Logistics and more to come). With more than one active, they work as one: a single fulfilment panel on each order, a single orders column, a warning if products are left assigned to a fulfiller whose plugin is gone, and Tools → "Wareferry: switch fulfiller" to move products from one fulfiller to another with a preview.

= Pro =

For stores that ship in volume:

* Automatic sending when an order reaches a status, bulk actions, tracking updates every two hours and, optionally, order completion on delivery.
* Stock sync every hour from WINIT's batch inventory, minus orders the warehouse has not reserved yet, with a minimum shelf life to sell.
* Batches and dates: per-product panel, a batch report with CSV export, a weekly "batches expiring" email, an optional "Best before" date on product pages, and traceability (which batch each order received, with a recall search).
* Several WINIT warehouses chosen by destination country.
* Routing rules when a product is stocked at more than one fulfiller (by country, by stock, by priority), a "partially shipped" email, scheduled switches and re-sending of unpicked orders.
* Delivery cost estimate before sending, from WINIT's own quote.

= Compatibility =

* WooCommerce High-Performance Order Storage (HPOS) and the legacy order storage.
* WooCommerce Cart and Checkout blocks.
* Translations: Spanish; Chinese (draft).

= Disclaimer =

Wareferry for WINIT is an independent project. It is not affiliated with, endorsed by or sponsored by WINIT. "WINIT" is used only to describe what the plugin connects to.

== External services ==

This plugin connects to the WINIT open API (https://openapi.winit.com.cn/openapi/service; https://sandboxopenapi.winit.com.cn/openapi/service when the sandbox is turned on), the service of WINIT, the overseas warehouse company that fulfils your orders. It is needed for everything the plugin does, and it is only used with the WINIT account whose credentials you enter in the settings.

* When an order is sent to WINIT (by hand, or automatically in Pro): the recipient's name, company, delivery address, phone number and email address, the order reference, the SKUs and quantities, and the declared value of each line.
* When the plugin checks an order (in the minutes after sending it, and from the order screen): the order reference, to read its status and tracking.
* When you open the settings or test the connection, and when stock is synced (Pro): your WINIT credentials, to list warehouses and delivery services and to read stock levels per SKU.
* When you ask for a cost estimate (Pro): the destination address and the SKUs and quantities of the order.

Nothing is sent while visitors browse your store or check out. WINIT privacy policy: https://seller.winit.com.cn/Public/Template/PrivacyPolicy.html (Australia: https://seller.winit.com.cn/Public/Template/AuPrivacyPolicy.html). WINIT publishes no separate terms of service for its API: its use is governed by your own agreement with WINIT (https://www.winit.com/en/).

The "More plugins" link at the bottom of this plugin's settings (WooCommerce > Settings > Integration) lists the author's other plugins from a list included in this plugin; nothing is downloaded. When an administrator opens it, the browser shows those plugins' icons from WordPress.org (ps.w.org), as WordPress's own plugin installer does.

== Frequently Asked Questions ==

= What do I need from WINIT? =

A WINIT seller account (万邑联) with stock in a WINIT warehouse, and your own app on WINIT's developer portal (developer.winit.com.cn). Sign in there with your seller account, create the app under My apps (我的应用), and authorise it with its authorisation link (获取授权链接). The plugin then needs your seller account and token, and the app's client ID, client secret and platform code. The app is yours: its secret stays in your store, and your orders go straight from your store to WINIT. The manual has the steps: https://wareferry.com/support/manual/#winit

= How do I try it without a WINIT account? =

WINIT's developer portal offers sandbox apps and a shared sandbox seller. Without any account, sites whose environment type is `local` or `development` use a simulated warehouse; you can turn it on elsewhere with `define( 'WFWINIT_MOCK_API', true );` in `wp-config.php`. Never use it on a live store: simulated orders are not shipped.

= Does it work with HPOS? =

Yes. The plugin declares compatibility with High-Performance Order Storage and only reads and writes order data through the WooCommerce order API.

= Does WINIT get access to my store? =

No. Many fulfilment connectors ask you for WooCommerce API keys or a shop manager account, which lets the logistics company read all your orders and customers. This plugin works the other way round: your store sends each order to the warehouse, and WINIT never gets credentials to your store.

= What data is sent to WINIT? =

Only what is needed to ship an order that goes to the warehouse: the recipient's name, address, phone and email, the SKUs and quantities, and the unit prices and order total as the declared value (when every line has a price). Other orders, other customers and your order history are never sent. Nothing is sent when customers browse your store or check out.

= Some delivery methods ask for a house number. What do I do? =

WINIT needs a separate house number for some countries and delivery methods (Germany, for example), and WooCommerce keeps it inside the first address line. Ask your WINIT sales manager for the "Address Correction Agreement": with it, WINIT extracts the house number from the address itself.

= Do I need to collect the customer's phone number? =

Most of WINIT's delivery methods require it, so keep the phone field enabled at checkout. The plugin sends the shipping phone, or the billing phone when there is none.

= Can one store order become several WINIT orders? =

Yes, WINIT may split an order. The plugin looks up every WINIT order made from yours and shows all their tracking numbers.

== Changelog ==

= 0.1.10 =
* The settings screen walks through connecting with your own WINIT app: create it on the developer portal, authorise it, and copy the five values, with a link to the manual.
* The connection test names exactly which WINIT values are missing, and a failed signature says what to check (the client secret, or a token refreshed after authorising).

= 0.1.9 =
* Pro: fixed a fatal error ("Class WC_Email not found") that could stop the Pro version from loading.
* On local and development sites, the settings screen and the connection test say when the simulated warehouse is in use and how to turn it off, and its warehouse and service lists are no longer kept after switching to the real API.
* An order check that finds the same state again no longer adds an order note.
* The fulfiller assigned to each order line is no longer shown as item meta on the order screen.
* Pro: the batches panel shows only on products this plugin handles, with a Warehouse column when the batches are in more than one warehouse.
* Pro: the batch report names variations in plain text.

= 0.1.8 =
* The warehouse list no longer guesses a country from the warehouse code: WINIT confirmed the code prefix is not a reliable country.
* The token help text no longer says authorisations expire after 18 months: they stay valid until you revoke them.

= 0.1.7 =
* The "More plugins" list is included in the plugin: nothing is downloaded from davefx.com any more.
* Each order line carries its unit price, and the order total is sent as declared value, as WINIT recommends.
* Quotes, backslashes and semicolons are removed from the order data sent to WINIT, and the 40-character limit of the order number counts characters, not bytes.
* Orders are voided at WINIT only in the statuses where WINIT allows it; a packed or shipped order is reported as not cancellable without calling WINIT.
* Tracking understands every WINIT scan type, including in-transit and exception events.
* The warehouse list shows each warehouse's country.

= 0.1.6 =
* When the store cancels or fully refunds an order already sent, the plugin asks WINIT to cancel it too.
* The site administrator gets an email when WINIT rejects an order (filter `wfwinit_failure_notice_recipient` to change or turn off the recipient).
* An unexpected error while sending an order no longer leaves it stuck: it is checked again like a connection error.
* Pro: one order that fails during the scheduled tracking sync no longer stops the others.
* Pro stock sync: an incomplete or malformed stock answer from WINIT stops the sync and changes nothing, instead of setting products to 0.
* Pro stock sync: orders cancelled at the warehouse while still open in the store count as pending; refunded units do not.
* Pro stock sync: the stock is moved by the difference, so a sale made while the sync runs is not given back; products are saved only when their batches change; only one run at a time, and a run that reads too slowly writes nothing.

= 0.1.5 =
* The styles of the "More plugins" list are loaded with wp_add_inline_style() instead of a style tag.

= 0.1.4 =
* Optional "Order reference prefix" setting: goes before the order number in the reference sent to the warehouse, so stores that share one warehouse account, or a reinstalled store numbering again, do not have orders rejected as duplicates.
* When WINIT says the seller account has not authorised the app, the error explains how to fix it and keeps the authorisation link; the settings note that the seller account is case-sensitive.
* An order number WINIT already has (error 02020240140) is no longer a failure: the plugin checks the order and links it to the existing WINIT order, so a send whose response was lost cannot end up failed.

= 0.1.3 =
* The readme documents the WINIT API as an external service: what is sent, when, and WINIT's privacy policy.
* Translations come from translate.wordpress.org; the plugin no longer bundles them in the free version.

= 0.1.2 =
* Hooks to customise what is sent: change the SKU or the whole list of lines of an order (an empty list skips the order), the recipient, the warehouse and service per order, hold an order back, adjust the synced stock.
* A "not found" right after sending no longer allows a resend: the order is checked again for 20 minutes, so a fulfiller that lists new orders late cannot get a duplicate.
* The order panel shows only the warehouses an order concerns.
* "More plugins" is a link at the bottom of the settings, and downloads nothing until opened.
* The suggested privacy text says exactly which contact details are sent.

= 0.1.1 =
* The Freemius SDK now lives in vendor/freemius, the layout agreed with the WordPress.org plugin review team.

= 0.1.0 =
* First release: settings, order flow, tracking, voiding, privacy text, Spanish and Chinese (draft) translations.
* Wareferry family layer: one panel and one orders column for every fulfiller, conflict warnings, assistant to switch fulfillers.
