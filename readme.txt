=== NSOL Margin Ledger for WooCommerce ===
Contributors: naumananwar
Tags: profit, cost of goods, analytics, reports, woocommerce
Requires at least: 6.5
Tested up to: 7.1
Requires PHP: 8.1
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

See real profit, not just revenue: product costs, expenses, fees and refunds turned into a clear profit & loss for your WooCommerce store.

== Description ==

WooCommerce tells you how much you sold. **NSOL Margin Ledger for WooCommerce** tells you how much you kept.

Enter what your products cost you and add your running expenses. The plugin then calculates profit for every order and shows it as a clear profit & loss statement, per-product margins, customer value and stock insights, all inside your WordPress admin.

= What you get =

* **Overview dashboard** with net revenue, net profit, margin, orders, average order value and refunds, compared with the previous period, plus a daily revenue and profit chart.
* **Profit & loss statement**: gross revenue → refunds → net revenue → cost of goods → gross profit → shipping, payment fees and expenses → net profit, line by line.
* **Product profitability**: units, revenue, cost of goods, gross profit and margin for every product and variation. Spot loss-makers and low-margin products.
* **Product costs editor**: enter costs for all products and variations on one screen. A variation without its own cost uses its parent's cost.
* **Expenses**: record overhead (rent, ads, software, salaries) or costs linked to a specific order.
* **Customers**: new vs returning customers, repeat purchase rate, lifetime revenue and profit, and segments (VIP, loyal, at risk, inactive and more).
* **Inventory**: stock value at cost, low-stock and out-of-stock products, and how many days of stock are left at the current sales rate.
* **Sales analytics**: revenue by payment method, order status and day of the week.
* **Forecast**: a simple, explained projection of revenue and profit from your last 28 days.
* **Business insights**: daily automatic checks for sales drops, loss-making products, rising refunds, high payment fees and stock problems, with thresholds you control.
* **CSV exports** for your accountant: daily P&L, order profit, product profitability, expenses and customer value.
* **WhatsApp reports (optional)**: a daily summary and stock alerts sent through the official WhatsApp Business Cloud API, using your own Meta account.

= Honest numbers =

* Revenue is never shown as profit.
* When a product has no cost entered, its profit is marked as incomplete (*) instead of silently treating the cost as zero.
* Orders in a currency other than your store currency are counted separately and never added to your totals.
* Estimated payment fees are flagged as estimates.
* Every formula is explained in the plugin's Help tab.

= Your rules =

Choose how profit is calculated: order date or payment date, which order statuses count, whether tax and shipping are revenue, whether discounts reduce revenue or count as a marketing cost, whether refunded goods return to stock, and how payment fees are estimated per gateway. Change a rule and every past order is recalculated in the background.

= Built for WooCommerce =

* Compatible with High-Performance Order Storage (HPOS).
* All order data is read through WooCommerce's own APIs.
* Heavy work (importing past orders, recalculations) runs in the background with Action Scheduler, so your admin and checkout stay fast.

= Trademarks =

WooCommerce is a trademark of Automattic Inc. NSOL Margin Ledger for WooCommerce is an independent plugin by Nauman Anwar and is not affiliated with, endorsed by or sponsored by Automattic or WooCommerce.

== Installation ==

1. Make sure WooCommerce is installed and active.
2. Install the plugin from **Plugins → Add New**, or upload the zip file.
3. Activate it. Past orders are imported in the background automatically.
4. Open **Margin Ledger → Overview** and follow the 3-step checklist: enter product costs, review the profit rules, and add your running expenses.

== Frequently Asked Questions ==

= Why does my profit have an asterisk (*)? =

Some products in those orders have no cost entered, so the cost of goods is understated and profit is overstated. Go to **Margin Ledger → Product Costs**, filter by "Missing cost only", and enter the costs. Past orders are recalculated automatically.

= Do costs I enter today change past profit? =

A product's first cost applies to all of its past orders, since there was no cost before. Changing an existing cost applies from that day on, so your past profit stays as it was.

= Does it work with multiple currencies? =

Totals are always in your store currency. Orders in other currencies are counted and listed separately; amounts in different currencies are never added together.

= Does it slow down my store? =

No. Orders are recorded in the background shortly after they change, and reports read from the plugin's own summary tables.

= Is customer data sent anywhere? =

No. All calculations happen on your server. Guest customers are identified by a one-way hash of their email; the plugin does not store email addresses. The only external connection is the optional WhatsApp feature, described below, which you have to set up yourself.

= What happens to my data if I delete the plugin? =

By default, your costs, expenses and reports are kept so you can reinstall without losing anything. To remove everything when the plugin is deleted, turn on **Settings → Data & sync → Delete all data when the plugin is deleted**.

= How do I record what I pay for shipping? =

Add it as an expense linked to the order, or have a developer use the `nsolml_order_shipping_cost` filter to supply it from your shipping provider.

== External services ==

This plugin connects to one external service, and only if you turn it on.

**WhatsApp Business Cloud API (Meta Platforms)**
Used to send WhatsApp messages: the optional daily sales summary, low-stock and out-of-stock alerts, and test messages, all to the phone number you enter on the WhatsApp Reports page.

* When: only after you enter your own WhatsApp Business phone number ID and access token, and only when a report or alert is due or you press "Send test message".
* What is sent: the recipient phone number you entered, the message template name, and the message values (store name, date, sales and profit figures, order count, product names and stock levels). No customer data is sent.
* Where: `https://graph.facebook.com`
* Terms of service: https://www.whatsapp.com/legal/business-terms/ and https://developers.facebook.com/terms/
* Privacy policy: https://www.whatsapp.com/legal/privacy-policy and https://www.facebook.com/privacy/policy/

No other data leaves your site. The plugin has no tracking, analytics or advertising.

== Screenshots ==

1. Overview: key numbers, the getting-started checklist and the daily revenue and profit chart.
2. Profit & loss statement compared with the previous period.
3. Product profitability with margins and status.
4. Product costs editor.
5. Profit rules settings.

== Changelog ==

= 1.0.0 =
* First public release.
