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

    public function check(array $invoice, ?callable $onReceipt = null): string
    {
        if (self::$state === 'observed-failure') {
            $onReceipt();
            throw new \RuntimeException('RPC failed after API receipt');
        }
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
Collect::$state = 'pending';
$liveStore = new Store($db, $config['treasury'], false);
$purchase = $buy(['transactionId'=>'guard', 'testMode'=>false]);
$secret = basename($purchase->getRedirectUrl());
$ref = $purchase->getTransactionReference();
$valid = static fn($input, $id) => $input === ['transactionId'=>'guard','total'=>'5.00','currency'=>'USD'] && $id === $ref;
rejects(fn()=>$liveStore->view($secret));
rejects(fn()=>$liveStore->view($secret, static fn()=>1));
rejects(fn()=>$liveStore->view($secret, static fn()=>false));
$reads = 0;
$changed = static function () use (&$reads) { return ++$reads === 1; };
rejects(fn()=>$liveStore->view($secret, $changed));
ok($reads === 2);
ok($liveStore->view($secret, $valid)['invoice']['address'] !== null);
putenv('SP_TREASURY='.$config['treasury']);
putenv('SP_DB='.$db);
putenv('SP_MODE=live');
putenv('SP_AUTOLOAD');
putenv('SP_ORDER_GUARD');
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['REQUEST_URI'] = '/pay/status/'.$secret.'/';
$read = static function (): array {
    http_response_code(200);
    ob_start();
    require __DIR__.'/../public/index.php';
    return json_decode(ob_get_clean(), true, 8, JSON_THROW_ON_ERROR);
};
ok($read() === [] && http_response_code() === 503);
putenv('SP_ORDER_GUARD='.__DIR__.'/guard.php');
putenv('SP_TEST_REFERENCE='.$ref);
ok($read()['state'] === 'pending' && http_response_code() === 200);
putenv('SP_TEST_REFERENCE=another');
ok($read() === [] && http_response_code() === 503);
$wallet = '0x'.str_repeat('7',40);
rejects(fn()=>(new Store($db,$wallet,false))->view($secret,$valid));
Collect::$state = 'observed-failure';
rejects(fn()=>$liveStore->view($secret,$valid));
Collect::$state = 'pending';
$view = $liveStore->view($secret,$valid);
ok($view['state'] === 'confirming' && $view['invoice']['address'] === null);
Collect::$state = 'paid';
ok($done(['transactionId'=>'guard','transactionReference'=>$ref,'testMode'=>false,'treasury'=>$wallet])->isSuccessful());
ok($liveStore->view($secret)['invoice']['address'] === null);
Collect::$state = 'confirming';
$test = $buy(['transactionId'=>'partial']);
$testKey = basename($test->getRedirectUrl());
ok($store->view($testKey)['invoice']['address'] === null);
Collect::$state = 'pending';
ok($store->view($testKey)['state'] === 'confirming');
Collect::$state = 'expired';
ok($store->view($testKey)['state'] === 'review');
echo "$count checks passed\n";
