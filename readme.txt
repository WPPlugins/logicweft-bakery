=== LogicWeft Bakery – Custom Cake Orders, Lead Times and Pre-Orders for WooCommerce ===
Contributors: logicweft
Tags: bakery, cake order form, pre-orders, order lead time, delivery date
Requires at least: 6.6
Tested up to: 7.2
Requires PHP: 8.1
WC requires at least: 9.5
WC tested up to: 11.3
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Custom cake orders and bakery pre-orders for WooCommerce: an order lead time and a daily order limit per product, cake options, and a pickup date.

== Description ==

LogicWeft Bakery is for bakeries, home bakers and cake studios that take custom cake orders and bakery pre-orders in their own WooCommerce store. Mark a product as made to order, say how much notice it needs and how many you can make in a day, and add the choices a customer makes: size, flavour, filling, a message on the cake. Your product page becomes the cake order form. At checkout the customer picks a pickup or delivery date you can really meet, and you see what to bake each day.

Every order stays a normal WooCommerce order, so your payment methods, taxes, coupons, emails and reports keep working. Nothing is locked, there are no limits on products, options or orders, and the plugin sends no data to outside services.

= Order lead time per product =
* Any simple or variable product can be made to order
* A notice period (order lead time) per product, in hours or days, up to 60 days, and a usual notice for the whole bakery
* The date picker never offers a date that is too soon: with 48 hours' notice and a day that starts at 9:00, Friday can be ordered until Wednesday 9:00
* In a cart with several products the longest notice wins, and the picker says which product sets the earliest date
* Worked out in your site's time zone, so a clock change never moves a deadline

= Daily order limit =
* A daily limit per product (the sizes of a variable product count together) and one for the whole bakery
* A day at its limit shows as full and cannot be chosen
* The date is held while the customer checks out, then booked when the order is paid
* Two customers can never take the last place on a day at the same moment
* When staff change the items of a booked order or refund some of them, the day's count follows

= Cake options and a cake order form =
* Option groups you reuse across products: one choice (flavour), several choices (extras) or typed text (a message on the cake)
* Each choice can add to the price, and a message can have a character limit
* Required groups, a minimum and maximum number of choices, and a default choice
* The options show on the product page with the price including them, in the cart, at checkout, on the order, in WooCommerce's emails and in My Account

= A pickup or delivery date at checkout =
* One date picker on the Checkout block and on the classic checkout
* Pickup or delivery follows the WooCommerce shipping method the customer chooses; delivery areas and fees stay your WooCommerce shipping zones
* Optional time windows for pickup and for delivery
* Weekly closed days and holidays cannot be chosen; days that are too soon, closed or full are shown with the reason
* The due date on the order received page, in emails, in My Account, and as a column and filter in the admin orders list

= The bake list and the Operator App =
* A web app for staff at yoursite.com/bakery-app/ that installs to a tablet or phone home screen
* Bake list: for each day, the totals by product, size and option, then every order
* Order: the items with their options and the message exactly as typed, the customer, the due date, and one tap to the next status: New, In progress, Ready, Collected or Delivered
* Calendar: units booked against the daily limit for the coming weeks, and closed days
* Move an order to another date, with the day's limits checked; adding to a full day is a deliberate, recorded step
* Print the day's bake list and one order sheet per cake
* Status changes made while the Wi-Fi is down are kept on the device and sent when it is back

= For the bakery owner =
* Bakery owner, bakery manager and baker roles, each seeing only what it needs
* A setup wizard, and an optional demo bakery to try everything first
* WP-CLI commands for the demo, the readiness checks and the day counters
* Privacy tools: personal data export and erasure, and suggested privacy policy text
* Works with HPOS and the older order storage
* Translation-ready

== Installation ==

1. Install and activate WooCommerce 9.5 or later.
2. Install LogicWeft Bakery from Plugins → Add New, or upload the zip under Plugins → Add New → Upload Plugin, and activate it.
3. Open Bakery → Set up and follow the steps: how you sell, pickup and delivery, your first made-to-order product, and your staff. It takes a few minutes, and you can load a demo bakery to try everything first.
4. On the Bakery tab of each product, tick "Made to order" and set its notice, its daily limit and its option groups.
5. Staff open the Operator App at yoursite.com/bakery-app/ on a tablet or phone and sign in with their WordPress account.

== Frequently Asked Questions ==

= Does it need WooCommerce? =

Yes. Made-to-order products are WooCommerce products and every order is a WooCommerce order, so WooCommerce 9.5 or later must be active.

= Does every product need a date? =

No. Only products you mark as made to order ask for a date; a cart without one checks out as usual. A setting makes every product made to order.

= Are there limits on products, options or orders? =

No. There are no limits on products, option groups, choices, orders or staff, and nothing is time-limited.

= How does the order lead time work? =

A date can be chosen when the start of the bakery's day on that date is at least the product's notice away. With 3 days' notice and a day that starts at 9:00, a cake for Saturday can be ordered until Wednesday 9:00. A product without its own notice uses the bakery's usual notice.

= What happens when two customers want the last cake of a day? =

Only one of them gets it. Choosing a date holds the units for a few minutes, and every hold and booking is one database transaction. The other customer sees "That day has just filled up. Please choose another date."

= What if a payment arrives after the hold ran out? =

The units are taken again when the day still has room. When it is full, the order is flagged on the bake list and a manager moves it to another date or adds it to the day on purpose. A day is never overbooked silently.

= How do pickup and delivery work? =

LogicWeft Bakery adds no shipping methods. The customer chooses one of your WooCommerce shipping methods: local pickup counts as pickup, any other method as delivery, and a shop with no shipping method treats every order as pickup. Delivery areas and fees are your WooCommerce shipping zones.

= Can I change an order's date, or its items, later? =

Yes. A manager moves an order to another date in the Operator App or on the order screen in wp-admin, and the day's limits are checked. When you change the items of a booked order in wp-admin or refund some of them, the units the order holds on its day follow; when the day has no room for more, the order is flagged for a manager to decide.

= Does it send emails or text messages? =

It adds the due date, the time and the options to WooCommerce's own emails. It sends no emails or text messages of its own.

= Does it work with the Cart and Checkout blocks and HPOS? =

Yes, both, as well as the classic checkout and the older order storage.

= Can I run more than one bakery from one site? =

LogicWeft Bakery runs one bakery per site.

= Does it work with page cache plugins? =

Yes. The Operator App and every answer of the plugin's REST API tell cache plugins and host caches not to cache them, and a product page served from a cache fetches a fresh form token the first time a customer touches its options.

= Does the Operator App work offline? =

Status changes made while the connection is down are kept on the device and sent when it is back. Moving an order to another date needs a connection, because the day's limits must be checked.

= Where is my data stored? =

In your own WordPress database. Nothing is sent to LogicWeft or anyone else. Customers' data can be exported and erased with the WordPress privacy tools.

= What happens to my data if I remove the plugin? =

Nothing is deleted unless you turn on "Delete all data on uninstall" in the settings. WooCommerce orders and products always stay.

== Screenshots ==

1. A cake's product page: size, flavour, extras and a message on the cake, with the price including the options.
2. The date picker at checkout: days that are too soon, closed or full cannot be chosen, and say why.
3. The Operator App's bake list on a tablet: the day's totals by product, size and option, then each order.
4. An order in the Operator App: the options, the message on the cake, the customer and the next status.
5. The calendar: units booked against the daily limit for each day, and closed days.
6. Option groups in the admin: one choice, several choices or typed text, each choice with its price.
7. The Bakery tab of a product: made to order, notice, daily limit and option groups.
8. Settings: the usual notice, the days you take orders for, the bakery's daily limit and how long a date is held.
9. The setup wizard's first step.

== External services ==

LogicWeft Bakery does not send data from your site to any outside service, and it loads no remote scripts, styles, fonts, images or sounds. It has no analytics and no update checks of its own.

= Phone links in the Operator App (on a staff tap only) =
The order screen of the Operator App shows the customer's phone number as a `tel:` link. Nothing is sent when the page loads. When a member of staff taps the number, the phone app of their own device dials it. The plugin itself contacts no service.

== Source code and build ==

The JavaScript and CSS in `assets/` are compiled. Their human-readable source ships with the plugin in `apps/`: the checkout date picker (`apps/checkout`), the product page's option script (`apps/product`), the Operator App and its service worker (`apps/operator`), the admin screens for option groups, closed days and settings (`apps/admin`), the shared stylesheets (`apps/ui`) and the shared Operator App shell, components and design tokens (`apps/wc-ops-core-ui`), written in TypeScript and React.

To rebuild `assets/` from that source, use Node.js 20 or newer and pnpm 10 or newer in the plugin folder:

`pnpm install && pnpm build`

The build uses Vite, TypeScript and React, as listed in the `package.json` files. React itself is not bundled: the apps use the copy that ships with WordPress. The PHP code is not compiled. The shared operations library it uses ships as readable PHP in `vendor-prefixed/` (GPL-2.0-or-later), namespaced under `LogicWeft\Bakery\Vendor` so it never clashes with other plugins.

== Third-party libraries ==

Everything bundled is GPL-compatible. The licence texts are in the plugin's `licenses/` folder.

* wc-ops-core, LogicWeft's shared WooCommerce operations library (GPLv2 or later, by the same author). PHP in `vendor-prefixed/` under the `LogicWeft\Bakery\Vendor` namespace, so it cannot clash with another plugin's copy; its UI source in `apps/wc-ops-core-ui`.
* The capacity guard, checkout date picker, order status changes and printing adapted from LogicWeft Dispatch, bake list totals from LogicWeft Meals, and option groups from Plattivo (GPLv2 or later, LogicWeft's own code).
* Workbox 7 (MIT) with idb (ISC), in the Operator App's service worker.

No fonts or sound files are bundled.

== Changelog ==

= 1.0.0 =
* First public release.
* Made-to-order products with a notice period and a daily limit per product, and a daily limit for the whole bakery.
* Option groups: one choice, several choices or typed text, with prices, on the product page, in the cart and on the order.
* A pickup or delivery date at checkout on the Checkout block and the classic checkout, with optional time windows, weekly closed days and holidays.
* Holds while the customer checks out and a capacity guard that never overbooks a day.
* The due date and options in WooCommerce's order pages, emails, My Account and the admin orders list.
* Operator App: bake list, order screen, calendar, moving an order to another date, printing the bake list and order sheets, with offline status changes.
* Setup wizard, an optional demo bakery and WP-CLI commands.
* Privacy: personal data export and erasure, and suggested policy text.
* Translation template.

== Upgrade Notice ==

= 1.0.0 =
First public release.
