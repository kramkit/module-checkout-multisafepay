# KramKit Checkout for MultiSafepay

This optional Magento module lets KramKit Checkout use the hosted payment methods of the official MultiSafepay Magento extension. Magento places the order, MultiSafepay attaches its payment link, and the shopper continues through MultiSafepay's Magento redirect controller. The official extension handles transaction creation, status updates, success, and cancellation.

The adapter checks local Magento configuration and prepares a fresh redirect reference for each placement attempt. It adds no storefront JavaScript, customer fields, or remote requests.

## Install with Composer

This release candidate is for staging and provider sandbox testing. From your staging Magento project root, install the exact candidate with Composer.

```sh
composer require 'kramkit/module-checkout-multisafepay:0.1.0-rc.1'
```

## Requirements and installation

Use Magento 2.4.7 or later within the 2.4 release line, PHP 8.2 or later within the 8.x release line, and KramKit Checkout 0.6.2 or a later 0.6 release. The supported MultiSafepay package line is 4.4.2 through 4.4.x. The contract was checked against official meta-package 4.4.2, ConnectCore 3.21.2 and ConnectFrontend 3.2.2. Follow the [official MultiSafepay installation and configuration guide](https://docs.multisafepay.com/docs/magento-2).

1. Install `multisafepay/magento2:~4.4.2` and enable its Magento modules.
2. Install `kramkit/module-checkout-multisafepay` or extract this module to `app/code/KramKit/CheckoutMultiSafepay`. Enable `KramKit_CheckoutMultiSafepay` and run the Magento setup and deployment steps for your environment.
3. Configure the MultiSafepay environment and credentials at the applicable store scope. Activate the desired methods both in MultiSafepay and in its Magento settings.
4. In KramKit Checkout settings, include the desired MultiSafepay methods in the allowed payments for that store view. Use the same Magento store scope when checking payment availability.

## Hosted payment eligibility

Magento and the official MultiSafepay module determine cart-level availability, including restrictions for country, currency, shipping, amount and customer group. KramKit adds these hosted flow requirements.

| Method configuration | Requirement |
| --- | --- |
| MultiSafepay payment page, supported bank transfers, redirect-capable payment methods and supported gift cards | The configured transaction type must be `redirect`. |
| Card payment, American Express, Maestro, Mastercard, Visa | Set Payment Type to Redirect and turn off Vault. |
| Billink, Pay After Delivery and Pay After Delivery Installments through the newer MultiSafepay integrations, in3 Business | Set Payment Type to Redirect and retain the redirect transaction type. |
| iDEAL \| Wero | Enable **Show MultiSafepay payment page** and turn off Vault. |
| Bancontact and Direct Debit | Use the redirect transaction type with Vault off. |

Use Magento's standard checkout for direct transactions, embedded payment components, wallet buttons, recurring payments, stored methods, MyBank issuer selection and custom generic gateways. KramKit also excludes carts whose saved payment data conflicts with a hosted handoff.

## Test before enabling

Start with MultiSafepay Test mode and the generic MultiSafepay payment page. Place a guest order and a signed-in order. Verify that each order redirects to the intended payment page and that the official extension handles successful payment and cancellation as expected. Run the same checks for each store view and method you plan to enable.

If a method is missing from KramKit Checkout, check the store's MultiSafepay configuration, the KramKit allowed payment list and Magento's available payment methods for the cart. For errors after order placement, use the order history and the official extension's payment diagnostics.

## Third-party software

KramKit develops this extension independently. Product names identify compatible services and software. The trademarks belong to their respective owners. References to these products do not imply sponsorship or endorsement. The [MIT license](LICENSE) covers KramKit code. Each external package or service retains its own terms.
