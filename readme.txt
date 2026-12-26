=== CHIP for WooCommerce ===
Contributors: chipasia, wanzulnet, awisqirani, amirulazreen
Tags: chip
Requires at least: 6.3
Tested up to: 7.2
Stable tag: 2.2.10
Requires PHP: 7.4
License: GPLv3
License URI: http://www.gnu.org/licenses/gpl-3.0.html

CHIP - Digital Finance Platform. Securely accept one-time and subscription payments with CHIP for WooCommerce.

== Description ==

**CHIP for WooCommerce** is the official payment gateway plugin that connects your WooCommerce store to CHIP's powerful Digital Finance Platform. Accept payments seamlessly with Malaysia's leading payment methods.

= Why Choose CHIP for WooCommerce? =

* **WooCommerce Blocks Support** - Fully compatible with the new WooCommerce Blocks checkout experience
* **Multiple Payment Methods** - Accept FPX, Credit/Debit Cards, DuitNow QR, E-Wallets, and more
* **Subscription Payments** - Native support for WooCommerce Subscriptions
* **Tokenization** - Allow customers to save cards for faster checkout
* **Direct Post Integration** - Secure card payments without redirecting customers
* **Pre-Orders Support** - Works seamlessly with WooCommerce Pre-Orders
* **Authorize & Capture** - Delay capture for card payments until order fulfillment

= Supported Payment Methods =

* **FPX** - Malaysia's #1 online banking payment
* **FPX B2B1** - Corporate online banking
* **Credit/Debit Cards** - Visa, Mastercard, Maestro
* **DuitNow QR** - Malaysia's national QR payment
* **E-Wallets** - GrabPay, Touch 'n Go, ShopeePay, Maybank QRPay, and more via Razer
* **Buy Now Pay Later** - Atome
* **Stablecoin** - Accept stablecoin payments

= About CHIP =

CHIP is a comprehensive Digital Finance Platform specifically designed to support and empower Micro, Small and Medium Enterprises (MSMEs). We provide a suite of solutions encompassing payment collection, expense management, risk mitigation, and treasury management.

Our aim is to help businesses streamline their financial processes, reduce operational complexity, and drive growth. With CHIP, you gain a financial partner committed to simplifying, digitizing, and enhancing your financial operations for ultimate success.

= Documentation =

Integrate your WooCommerce site with CHIP as documented in our [API Documentation](https://docs.chip-in.asia).

== Screenshots ==

1. Gateway configuration - Enter your Brand ID and Secret Key to connect with CHIP.
2. Payment gateways overview - All CHIP payment gateways available in WooCommerce Payments settings.
3. Payment method settings - Configure accepted payment methods and card options.
4. Card payment form (Legacy) - Secure card input with Visa/Mastercard brand detection.
5. Unified payment method dropdown (Legacy) - Single dropdown listing FPX banks, e-wallets, DuitNow QR, and Card.
6. WooCommerce Blocks checkout - Modern checkout with the unified payment method dropdown.
7. Saved cards selection - Returning customers can pay with saved cards.
8. CHIP payment page - Secure hosted checkout for completing payment.
9. Order confirmation - Customer receives order confirmation after successful payment.
10. Order admin panel - View payment details including card brand and Purchase ID.
11. Capture payment - Capture pre-authorized payments when ready to fulfill.
12. Refund order - Process full or partial refunds directly from WooCommerce.
13. Site Health integration - Verify CHIP API connection status in WordPress Site Health.

== Changelog ==

= 2.2.10 2026-12-26 =
* Security - Debug logs now redact FPX buyer fields and customer notes, including multiline values and nested arrays.
* Security - Subscription payment-method-change callbacks now bind against the session purchase id instead of the signed payload id.
* Changed - Tested up to WooCommerce 11.4.1 and WooCommerce Subscriptions 9.6.0 (WC tested up to: 11.4).

= 2.2.9 2026-12-16 =
* Fixed - A saved card left on an order by an older version (one that belongs to another customer, or to another gateway) is no longer charged on renewal or pre-order, and is no longer moved onto a subscription. A saved card that no longer exists at checkout falls back to the payment page instead of a fatal error.

= 2.2.8 2026-12-16 =
* Fixed - The payment return no longer tells an outsider whether an order id or subscription id exists: a missing id gets the same answer as one that is not yours (same redirect, same notice, and the same message for an unverified signature).

= 2.2.7 2026-12-11 =
* Fixed - Every FPX bank in the dropdown now ships its logo. KAF (KAF Digital Bank), added in 2.2.6, showed a bare label because its logo file was missing.

= 2.2.6 2026-12-11 =
* Added - KAF (KAF Digital Bank) is now offered in the FPX bank list. Choosing it takes the customer straight to KAF's online banking page.
* Fixed - MBSB Bank is now offered for FPX B2B1 as well as FPX B2C.

= 2.2.5 2026-12-10 =
* Fixed - A return from the payment page that the payment gateway did not sign now has to prove it owns the order: the logged-in customer, the checkout session, or the order key. An order id alone can no longer open another customer's order-received page or change its status.
* Fixed - Returning from the payment page for an order that never recorded a payment now goes back to the pay page, or to the order-received page when the order is already paid, instead of showing a WordPress error page.
* Fixed - The payment description on the Blocks checkout is sanitized before it is rendered, so markup stored as entities cannot execute in a shopper's browser.
* Fixed - A payment that can still be paid (due or pending) no longer marks a pending order as failed; only an expired, cancelled, blocked or overdue purchase does.
* Fixed - Two concurrent capture requests can no longer capture the same authorization twice, and a capture is not attempted while another request holds the order.
* Fixed - Debug logs, error reports and the saved-card order notes no longer contain card data, payment tokens or customer contact details.
* Fixed - A payment callback larger than 1 MB is rejected before it is buffered.
* Changed - Changing a subscription's saved card from the order screen now requires the manage_woocommerce capability, like the payment settings screens, instead of edit_shop_orders alone.
* Changed - The public bank-list endpoint only calls the bank API when its three-minute cache has expired, and those refreshes are rate limited per caller so a busy checkout is never throttled.
* Changed - Test and release workflows pin every action to an exact version and request only the permissions each job needs.

= 2.2.4 2026-12-10 =
* Fixed - Changing the saved card or payment method of a subscription now has to match a purchase this store recorded for that subscription, so a payment started elsewhere cannot be used to authorise the change.
* Fixed - Accepting a mismatched payment now reads the payment back from the payment gateway and only completes an order when that payment is paid, so an order is no longer completed from the payload that created the purchase. The order notes the amount and currency received against the order total and currency.
* Fixed - A capture that succeeds at the payment gateway but cannot be marked paid on the order is now logged and reported once, instead of leaving two order notes that contradict each other.
* Fixed - An expired-authorisation marker is cleared when the order is authorised again or when the payment completes, so the order stops reading as expired.
* Fixed - Creating a payment method block on the CHIP Payment Methods screen is now all-or-nothing: a partial write is rolled back instead of leaving a block that cannot be edited or removed.
* Changed - Accepting a mismatched payment now requires the manage_woocommerce capability, because it marks an order paid for an amount the customer was not charged.
* Changed - Build and release workflows install JavaScript dependencies from the committed package-lock.json, so a build is reproducible.

= 2.2.3 2026-12-10 =
* Fixed - Saved card selection in the subscription change payment method form is now validated against the subscription's customer.
* Fixed - A payment callback is now matched to the order it completes: only that order's own purchase, or one of its earlier payment attempts, is accepted, and the paid amount and currency are checked before the order is completed.
* Fixed - Starting a payment method change for a subscription now requires permission to change that subscription.
* Fixed - A refund that the payment gateway does not confirm is now reported as failed in WooCommerce instead of being recorded as completed.
* Added - The chip_<gateway id>_payment_matches_order_amount filter lets an integration that changes the amount or currency of a purchase, such as a currency converter, confirm the figures it sent, so those orders are completed instead of being left on hold.

[See changelog for all versions](https://raw.githubusercontent.com/CHIPAsia/chip-for-woocommerce/main/changelog.txt).

== Installation ==

= Demo =

[Test with WordPress](https://tastewp.com/new/?pre-installed-plugin-slug=chip-for-woocommerce&pre-installed-plugin-slug=woocommerce&redirect=admin.php%3Fpage%3Dwc-settings%26tab%3Dcheckout%26section%3Dchip&ni=true)

= Minimum Requirements =

* PHP 7.4 or greater is required (PHP 8.0 or greater is recommended)
* MySQL 5.6 or greater, OR MariaDB version 10.1 or greater, is required

= Automatic installation =

Automatic installation is the easiest option -- WordPress will handle the file transfer, and you won't need to leave your web browser. To do an automatic install of CHIP for WooCommerce, log in to your WordPress dashboard, navigate to the Plugins menu, and click "Add New."

In the search field type "CHIP for WooCommerce," then click "Search Plugins." Once you've found us, you can view details about it such as the point release, rating, and description. Most importantly of course, you can install it! Click "Install Now," and WordPress will take it from there.

= Manual installation =

Manual installation method requires downloading the CHIP for WooCommerce plugin and uploading it to your web server via your favorite FTP application. The WordPress codex contains [instructions on how to do this here](https://wordpress.org/support/article/managing-plugins/#manual-plugin-installation).

= Updating =

Automatic updates should work smoothly, but we still recommend you back up your site.

== Frequently Asked Questions ==

= Where is the Brand ID and Secret Key located? =

Brand ID and Secret Key are available through our [merchant dashboard](https://gate.chip-in.asia). Navigate to Developer > Credentials after logging in.

= What currencies are supported? =

CHIP for WooCommerce supports MYR (Malaysian Ringgit) as the primary currency. Contact CHIP support for multi-currency options.

= Is this plugin compatible with WooCommerce Blocks? =

Yes! CHIP for WooCommerce fully supports the new WooCommerce Blocks checkout experience, including card payments, saved cards, and all payment methods.

= Can customers save their cards for future purchases? =

Yes. Enable "Allow Customers to Save Cards" in the gateway settings. Customers can then save their Visa, Mastercard, or Maestro cards for faster checkout.

= Why is my order showing "On Hold" status? =

Orders with "On Hold" status have pre-authorized payments awaiting capture. Go to the order page and click "Capture Payment" when ready to charge the customer.

= How do I capture a pre-authorized payment? =

Navigate to WooCommerce > Orders, open the order, and click the "Capture Payment" button in the order actions section. You can also enable auto-capture when order status changes to Processing or Completed.

= Does this work with WooCommerce Subscriptions? =

Yes! CHIP for WooCommerce supports WooCommerce Subscriptions with automatic recurring payments using saved cards. Tested with WooCommerce Subscriptions 9.5.0, WooCommerce 11.3.1, WordPress 7.2 and PHP 8.6.

= Does this work with WooCommerce Pre-Orders? =

Yes. Pre-Orders are supported with card tokenization. The saved card will be charged when the pre-order is released.

= Payment failed but money was deducted from my account? =

This is usually a temporary hold by your bank. If payment failed on CHIP's end, the hold will be released automatically within 1-7 business days depending on your bank.

= Why can't I see the CHIP payment option at checkout? =

Check the following:

1. Plugin is activated and gateway is enabled
2. Brand ID and Secret Key are correctly configured
3. Your store currency is supported (MYR)
4. Check Site Health (Tools > Site Health) for API connection status

= Is card data stored on my server? =

No. Card data is processed directly by CHIP's secure servers. Your WooCommerce store never handles or stores sensitive card information, ensuring PCI compliance.

= Are there any transaction fees? =

Transaction fees are determined by your CHIP merchant agreement. Contact CHIP sales for pricing details.

= Where can I find documentation? =

Visit our [API documentation](https://docs.chip-in.asia/) for technical reference.

= What CHIP API services are used in this plugin? =

**CHIP API** – `CHIP_ROOT_URL` (https://gate.chip-in.asia)

*Payment Operations:*

- `/purchases/` – Create payment
- `/purchases/{id}/` – Get payment status
- `/purchases/{id}/refund/` – Refund payment
- `/purchases/{id}/capture/` – Capture pre-authorized payment
- `/purchases/{id}/release/` – Release pre-authorized payment

*Card Token Operations:*

- `/purchases/{id}/charge/` – Charge saved card
- `/purchases/{id}/delete_recurring_token/` – Delete saved card

*Other:*

- `/payment_methods/` – Get available payment methods
- `/clients/` – Create clients

**FPX Health Check API** – `CHIP_FPX_ROOT_URL` (https://api.chip-in.asia/health_check)

- `/fpx_b2c` – FPX B2C bank status
- `/fpx_b2b1` – FPX B2B1 bank status

= How to clone CHIP for WooCommerce? =

Create a new class that extends **Chip_Woocommerce_Gateway** with your own customizations.

Then, hook it with filter **woocommerce_payment_gateways** and pass your class name to it.

Refer to **includes/class-chip-woocommerce-gateway-2.php** for an example.

= How to remove additional payment methods? =

Add this constant to your wp-config.php file:

`define( 'CHIP_WOOCOMMERCE_DISABLE_GATEWAY_CLONES', true );`

== Links ==

[CHIP Website](https://www.chip-in.asia)

[Terms of Service](https://www.chip-in.asia/terms-of-service)

[Privacy Policy](https://www.chip-in.asia/privacy-policy)

[API Documentation](https://docs.chip-in.asia/)

[CHIP Merchants & DEV Community](https://www.facebook.com/groups/3210496372558088)
