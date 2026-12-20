# Stapleport Collect for Omnipay 3

A third-party redirect gateway for PHP 8.2+ and a small, self-hosted checkout. Buyers pay a unique order address. Merchants supply a public EVM treasury address. No wallet secrets on the server.

[Try the standalone demo](https://zwjkflc.github.io/collect-checkout/) · [Verified test payment](https://blockscan-test.stapleport.com/tx/0x1aecdb5bf32927617e1cffbfb2844ef361f4c0f2c671f43402ffefba13684243)

| Feature | Default test mode | Live |
| --- | --- | --- |
| Chain and asset | Stapleport Testnet 78756, native USDSP | BNB Smart Chain Mainnet 56, USDT |
| USD, CNY and EUR pricing, connect wallet, switch or add network, send | Yes | Yes |
| Address QR, copy, countdown, verification and explorer | Yes | Yes |
| Claim test coins or pay without a wallet | Yes, subject to quota | Disabled |
| Successful completePurchase | Never | Exact verified receipt only |

## Install

Use a single host with 64-bit PHP, cURL, PDO SQLite, synchronized time and outbound HTTPS. Install via GitHub VCS. The Composer repository setting is required. Use your existing Omnipay HTTP adapter or install one as below.

```sh
composer config repositories.stapleport vcs https://github.com/ZWJKFLC/omnipay-stapleport
composer require zwjkflc/omnipay-stapleport:^0.1 php-http/guzzle7-adapter:^1
```

Create a new empty SQLite file outside the web root in a private, writable directory. Restrict access to the application and checkout processes. Use separate files for different stores, wallets and modes. Keep backups, including the active SQLite journal. Reusing or losing a database can disconnect a checkout from its original order.

For a local test, run this from the application root after setting SP_TREASURY to your public 0x address and SP_DB to the absolute path to your new file.

```sh
export SP_MODE=test
export SP_AUTOLOAD="$PWD/vendor/autoload.php"
checkout=vendor/zwjkflc/omnipay-stapleport/public
php -S 127.0.0.1:18892 -t "$checkout" "$checkout/index.php"
```

For production, use a dedicated HTTPS origin and route GET /pay/checkout/{key}/ and /pay/status/{key}/ to public/index.php. Pass these environment variables to PHP. Set SP_MODE=live and use a new private database. Disable response rewriting, caching and access logging of checkout keys. Rate-limit public requests. Never expose the parent folder or use a development server in production.

## Merchant integration

```php
require 'vendor/autoload.php';

$gateway = Omnipay\Omnipay::create('Stapleport')->initialize([
    'testMode' => getenv('SP_MODE') !== 'live',
    'treasury' => getenv('SP_TREASURY'),
    'database' => getenv('SP_DB'),
    'origin' => 'http://127.0.0.1:18892',
]);
$terms = ['transactionId'=>'shop-10001', 'amount'=>'0.85', 'currency'=>'EUR'];
$purchase = $gateway->purchase($terms)->send();
$reference = $purchase->getTransactionReference();
$checkoutUrl = $purchase->getRedirectUrl();
```

Use immutable terms from your own database. Replace the local origin with the fixed HTTPS origin before live use. Persist the reference next to the order **before** using the redirect URL. Serialize creation for each transaction ID. A repeated purchase uses the original quote. A terminal order has no redirect. Never take gateway options, payment state or reference from a browser.

Run this on a server timer for each outstanding order, including when the buyer closes the page.

```php
$response = $gateway->completePurchase($terms + ['transactionReference'=>$reference])->send();
$state = $response->getCode();
$mayFulfill = $response->isSuccessful();
```

Only fulfill on success and commit the paid transition exactly once inside your own order transaction. Repeat checks can return the same success. Keep pending and confirming orders open. Simulated payments never authorize delivery. Send expired orders, excess payments, late transfers and review states to reconciliation. Retry transport failures without issuing another payment request. No automatic refunds, browser return handler, inventory changes or merchant webhook are included.

CNY and EUR use [Frankfurter ECB reference rates](https://frankfurter.dev/), rounded up to the next cent and frozen at creation. USD is quoted 1:1. The QR contains the address only. For live payments use [BSC USDT](https://bscscan.com/token/0x55d398326f99059ff775485246999027b3197955) and BNB for gas. The server checks Collect and chain data against the stored invoice and baseline. Receipt at the order address precedes [sweeping to the treasury](https://collect.stapleport.com/developers/guides/sweep-costs/). Review costs, liquidity and independent reconciliation before going live.

## Verification

PHP 8.3 with omnipay/common 3.5.1, local SQLite and mobile Chromium. EUR 0.85 converted to 0.91 USDSP. A testnet transfer was confirmed at block 909 and completePurchase returned simulated. No mainnet funds used.

<img src="./test-paid.png" width="240" alt="Mobile checkout after a testnet payment">

Run `composer install`, `composer test`, then `cd ui && npm ci --ignore-scripts && npm test && npm run build`. The PHP tests replace the network transport with a local double. The bundled checkout is based on [Collect Checkout](https://github.com/ZWJKFLC/collect-checkout). See THIRD_PARTY.txt for licenses.

Need help with setup or a test payment? Use `/ask` in [Collect support on Discord](https://discord.gg/R2mCNM9GgT). Keep keys, checkout links and customer details private.
