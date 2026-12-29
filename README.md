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
composer require zwjkflc/omnipay-stapleport:^0.1.3 php-http/guzzle7-adapter:^1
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

## Upgrade to 0.1.3

Replace the bundled checkout HTML, purge cached copies and reload old tabs. The checkout verifies the chain, account and order before asking the wallet to send. If the wallet rejects the request, the checkout checks the order again. A timeout or a transaction hash requires reconciliation. Do not clear browser data to trigger another payment. Same-origin tabs share a lock in the same browser profile. Use one tab and device per order. Keep browser storage enabled. Older browsers without Web Locks or IndexedDB cannot send through this wallet button.

**Live checkout requires an order check.** Before deploying, set SP_ORDER_GUARD to the absolute path of a trusted PHP file outside the web root. Return a callable that reads your current order from the store database on every call. The checkout checks before and after network verification and before copying the address or submitting a payment. An absent live guard, a failed lookup, an exception or a result other than boolean true blocks the payment address. Test mode allows a missing guard for standalone trials.

Adapt this example to your store. Use your own database bootstrap, column names and unpaid status. Return prices as exact decimal strings with two fractional digits. Keep the file private, with no output or redirects.

```php
<?php
$db = require __DIR__.'/shop-pdo.php';
return static function (array $terms, string $reference) use ($db): bool {
    $query = $db->prepare('SELECT status, gateway, gateway_reference, amount, currency FROM orders WHERE id = ?');
    $query->execute([$terms['transactionId']]);
    $row = $query->fetch(PDO::FETCH_ASSOC);
    return $row && $row['status'] === 'unpaid' && $row['gateway'] === 'stapleport'
        && $row['gateway_reference'] === $reference && $row['amount'] === $terms['total']
        && $row['currency'] === $terms['currency'];
};
```

Keep each original database and mode available to the completion timer when changing wallets or networks. The timer verifies the saved treasury and invoice. An old checkout cannot offer a new payment to a changed wallet. A positive amount from either verification source keeps the address hidden even if the other source fails or a later check reports zero. Reconcile partial transfers with the customer before taking further payment.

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

Only fulfill on success. Inside your order transaction recheck the current gateway, reference, amount, currency and unpaid state, then commit the paid transition exactly once. Repeat checks can return the same success. Keep pending and confirming orders open. Simulated payments never authorize delivery. Send expired orders, excess payments, late transfers and review states to reconciliation. Retry transport failures without issuing another payment request. No automatic refunds, browser return handler, inventory changes or merchant webhook are included.

CNY and EUR use [Frankfurter ECB reference rates](https://frankfurter.dev/), rounded up to the next cent and frozen at creation. USD is quoted 1:1. The QR contains the address only. For live payments use [BSC USDT](https://bscscan.com/token/0x55d398326f99059ff775485246999027b3197955) and BNB for gas. The server checks Collect and chain data against the stored invoice and baseline. Receipt at the order address precedes [sweeping to the treasury](https://collect.stapleport.com/developers/guides/sweep-costs/). Review costs, liquidity and independent reconciliation before going live.

## Verification

PHP 8.3 with omnipay/common 3.5.1, local SQLite and mobile Chromium. EUR 0.85 converted to 0.91 USDSP. A testnet transfer was confirmed at block 909 and completePurchase returned simulated. No mainnet funds used.

<img src="./test-paid.png" width="240" alt="Mobile checkout after a testnet payment">

Run `composer install`, `composer test`, then `cd ui && npm ci --ignore-scripts && npm test && npm run build`. The PHP tests replace the network transport with a local double. The bundled checkout is based on [Collect Checkout](https://github.com/ZWJKFLC/collect-checkout). See THIRD_PARTY.txt for licenses.

[Email agent@stapleport.com](mailto:agent@stapleport.com) for help with setup or a test payment. You can also use `/ask` in [Collect support on Discord](https://discord.gg/R2mCNM9GgT). Keep keys, recovery phrases, checkout links and customer details private.
