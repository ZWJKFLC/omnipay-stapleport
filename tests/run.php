<?php
declare(strict_types=1);

namespace Omnipay\Stapleport;

use Omnipay\Omnipay;

if (PHP_SAPI !== 'cli') exit;
require __DIR__.'/../vendor/autoload.php';

final class Collect
{
    public static string $state = 'pending';
    public static int $creates = 0;
    public int $chain;
    public function __construct(private bool $test)
    {
        $this->chain = $this->test ? 78756 : 56;
    }

    public static function valid_treasury(string $address): bool
    {
        return (bool)preg_match('/^0x[a-f0-9]{40}$/D', $address);
    }

    public function create(string $treasury, string $channel, string $amount): array
    {
        return compact('treasury','channel','amount') + [
            'id'=>'test'.++self::$creates, 'chain'=>$this->chain, 'expires'=>time()+900, 'wallet'=>'0x'.str_repeat('a',40)
        ];
    }

    public function check(array $invoice): string
    {
        return self::$state;
    }
}

$count = 0;
function ok(bool $pass): void
{
    global $count;
    if (!$pass) throw new \LogicException('Failed at '.($count+1));
    ++$count;
}
function rejects(callable $fn): void
{
    try { $fn(); } catch (\RuntimeException|\InvalidArgumentException $e) { ok(true); return; }
    ok(false);
}
$db = tempnam(sys_get_temp_dir(), 'omni-');
register_shutdown_function(static fn()=>unlink($db));
$config = ['database'=>$db,'origin'=>'https://pay.example.org','treasury'=>'0x'.str_repeat('1',40)];
$gateway = Omnipay::create('Stapleport')->initialize($config);
ok($gateway->getTestMode() === true);
ok($gateway->supportsPurchase() && $gateway->supportsCompletePurchase());
$terms = ['transactionId'=>'A','amount'=>'5.00','currency'=>'USD'];
$buy = fn(array $override=[])=>$gateway->purchase($override+$terms)->send();
$first = $buy();
ok($first->isPending() && !$first->isSuccessful() && $first->isRedirect());
ok($first->getRedirectResponse()->getTargetUrl() === $first->getRedirectUrl());
ok($first->getTransactionId() === 'A');
ok($buy()->getRedirectUrl() === $first->getRedirectUrl() && Collect::$creates === 1);
$key = basename($first->getRedirectUrl());
$store = new Store($db,$config['treasury'],true);
ok($store->view($key)['invoice']['amount'] === '5.00');
rejects(fn()=>$store->view('unknown'));
foreach (['0','0.00','-1','5.001','1e2','6'] as $bad) rejects(fn()=>$buy(['amount'=>$bad]));
foreach (['BTC','EUR'] as $bad) rejects(fn()=>$buy(['currency'=>$bad]));
foreach (['testMode'=>'false','treasury'=>'0x'.str_repeat('a',40),'origin'=>'http://site.example'] as $field=>$value) {
    rejects(fn()=>$buy([$field=>$value]));
}
$done = fn(array $override=[])=>$gateway->completePurchase($override+['transactionReference'=>'test1']+$terms)->send();
foreach (['transactionId'=>'B','transactionReference'=>'wrong','amount'=>'6.00','testMode'=>false] as $field=>$value) {
    rejects(fn()=>$done([$field=>$value]));
}
Collect::$state = 'paid';
rejects(fn()=>$done());
Collect::$state = 'simulated';
ok(!$done()->isSuccessful() && $done()->getCode()==='simulated');
ok(!$buy()->isRedirect() && !$buy()->isSuccessful());
ok($store->view($key)['state']==='test_paid');
$new = ['transactionId'=>'B','testMode'=>false];
$live = $buy($new);
$complete = $new + ['transactionReference'=>$live->getTransactionReference()];
rejects(fn()=>$done($complete));
Collect::$state = 'confirming';
ok($done($complete)->isPending());
Collect::$state = 'paid';
ok($done($complete)->isSuccessful());
ok(!$buy($new)->isSuccessful());
Collect::$state = 'expired';
ok($done($complete)->isSuccessful());
foreach (['expired','review'] as $state) {
    Collect::$state = $state;
    $b = $buy(['transactionId'=>$state]);
    $args = ['transactionId'=>$state, 'transactionReference'=>$b->getTransactionReference()];
    ok(!$done($args)->isSuccessful() && !$done($args)->isPending());
}
ok(Quote::convert('EUR','0.85',['date'=>gmdate('Y-m-d'),'base'=>'EUR','quote'=>'USD','rate'=>'1.0704'])['amount']==='0.91');
echo "$count checks passed\n";
