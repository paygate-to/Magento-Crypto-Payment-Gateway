# Magento-Crypto-Payment-Gateway
Magento Crypto Payment Gateway Instant Payouts

Magento 2 crypto payment gateway with instant payouts. No KYC crypto payment gateway module for Magento Open Source, Adobe Commerce and Mage-OS, self hosted on your Magento store.

* Accept cryptocurrencies instantly, unique receiving address for every order.
* QR code displayed on your own store's order confirmation page making payment easy for the customer, or one Multicoin option where the customer picks any coin on the hosted checkout page.
* Precise payment detection, our bot will notify your store after confirming the transaction, marking orders as paid. Every notification is signed by PayGate and verified by the module.
* Once the customer sends to the specified receiving address, crypto will be instantly forwarded to your specified wallet without any delay or holds.
* No KYC and without any registration. Both the merchant and the customer stay anonymous.
* You can control who will handle the blockchain payment fees: the customer or you the merchant.
* The quoted coin amount is honoured for 3 hours, whatever the exchange rate does.
* If the customer sends less than the order total, the rest can be sent to the same address and both payments are added up.
* If the customer made a mistake sending to the wrong token or sending through the wrong network our system will still forward the crypto to you automatically for all supported tokens across all chains.
* Requires your own dedicated API endpoint, plus your own checkout domain for Multicoin, from the [white label guide](https://paygate.to/white-label-api-custom-domain-guide/). The shared api.paygate.to and checkout.paygate.to no longer accept store payments.
* No domain name? Use the free `workers.dev` address of a Cloudflare worker as your checkout domain, for example `paygate-api.your-subdomain.workers.dev` ([no-domain setup with screenshots](https://paygate.to/white-label-api-custom-domain-guide/#no-domain)).
* 1% flat rate fee + blockchain fees.
* You can accept payments worldwide without restrictions due to the decentralized nature of how cryptocurrencies work.
* Multi-currency support.
* Supported networks: BTC – BCH – Monero (XMR) - Zcash LTC – doge – ETH – TRC20 – ERC20 – BEP20 – Arbitrum – Polygon – AVAX-C – Optimism – Base – Solana – XRP Ledger [check the full list of supported coins and minimum order value per coin](https://paygate.to/crypto-payment-gateway-no-kyc-instant-payouts/#minimumorder).

> **The only crypto payment gateway with instant payouts for Solana (SOL), Monero (XMR), Zcash (ZEC) and Bitcoin (BTC).**
> Every payment is forwarded straight to your own wallet the moment it is confirmed: no holds, no sign up, no KYC. The same support is built into all our plugins and modules: WooCommerce, WHMCS, OpenCart, PrestaShop and Magento.

📘 **Step-by-step guide with screenshots:** [https://paygate.to/crypto-payment-gateway-no-kyc-instant-payouts/magento/](https://paygate.to/crypto-payment-gateway-no-kyc-instant-payouts/magento/)

# Install Guide

Requires Magento 2.4.4 or newer (Magento Open Source, Adobe Commerce or Mage-OS) with PHP 7.4 or 8.1 to 8.5. Works with the default Luma checkout.

**With Composer (recommended)**

```
composer config repositories.paygate-crypto vcs https://github.com/paygate-to/Magento-Crypto-Payment-Gateway
composer require paygate/module-crypto-payment:dev-main
bin/magento module:enable PayGate_CryptoPayment
bin/magento setup:upgrade
bin/magento setup:di:compile
bin/magento setup:static-content:deploy
bin/magento cache:flush
```

**Manually**

* Download this repository and copy its files to `app/code/PayGate/CryptoPayment/` in your Magento folder.
* Run the same `bin/magento` commands as above (`setup:di:compile` and `setup:static-content:deploy` are only needed in production mode).

# Settings

Go to **Stores >> Configuration >> Sales >> Payment Methods >> PayGate.to Crypto Payments**. Two payment options can be enabled on their own:

* **Individual coins**: the customer picks a coin at checkout and pays with the QR code on your order confirmation page. Tick the coins you want to accept and insert your wallet address for each of them.
* **Multicoin**: the customer picks any coin on the hosted multi-coin checkout page. Insert one wallet per network you want to accept.
* Required: paste your free dedicated API endpoint (api-….paygate.to) or your own API domain into **API Domain**, and your own checkout domain into **Custom Domain** (Multicoin). Until they are set, customers who choose PayGate see "This payment method is not set up yet".
* **Cancel Unpaid Orders After**: unpaid orders are cancelled after this many hours (48 by default, 0 = never) and their stock is released. Orders that received a payment are never cancelled automatically. Requires Magento cron.

A payment option stays hidden at checkout until it has at least one wallet. Use self-custodial wallets that you control, never exchange deposit addresses.

# How orders are handled

* The payment is created when the customer clicks **Place Order**. If PayGate cannot be reached, or the order total is below the minimum of the chosen coin, the order is not placed and the customer sees a clear message.
* The order is created with the status **Awaiting crypto payment** (state Pending Payment). The order confirmation page and the order e-mail show the amount, the address and a link to the payment page, which the customer can open again at any time. The payment status on that page updates by itself.
* Paid: the order is invoiced and moves to **Processing**; the invoice e-mail is sent.
* Underpaid: the order is put **On Hold** and the customer is asked to send the rest to the same address; once it arrives the order is completed automatically.
* Unpaid orders are cancelled after the **Cancel Unpaid Orders After** setting; Magento's generic 8-hour Pending Payment cleanup does not touch them. Once an order is cancelled its payment page tells the customer not to pay, and a payment that still arrives is added to the order as a note for you to review.
* A further payment for an order that is already paid is added as a note, so you can refund it.
* Orders can only be placed in currencies PayGate prices, so every payment can be valued.
* The admin order page shows the payment details (status, amounts received, transaction ids, IPN token for PayGate support). Log file: `var/log/paygate_crypto.log`.

The callback URL (`/paygatecrypto/callback/index`) must be reachable from the internet: do not put it behind a password, IP allow-list or maintenance mode. On Adobe Commerce with Website Restrictions enabled, allow this URL and the payment page (`/paygatecrypto/payment/*`) for guests.

Full guide: [paygate.to/crypto-payment-gateway-no-kyc-instant-payouts](https://paygate.to/crypto-payment-gateway-no-kyc-instant-payouts/)

# Screenshots

![Accepted Coins in Stores › Configuration › Payment Methods](docs/screenshots/mg-crypto-05-coins.png)

![Multicoin: Custom Domain and wallets including Solana, Monero and Zcash](docs/screenshots/mg-crypto-06-multicoin.png)

![Coin selection at checkout](docs/screenshots/mg-crypto-07-checkout.png)

![QR code payment box on the order confirmation page](docs/screenshots/mg-crypto-08-qr.png)

![Payment details on the admin order page](docs/screenshots/mg-crypto-10-admin-order.png)
