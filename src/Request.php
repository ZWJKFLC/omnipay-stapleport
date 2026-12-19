<?php
declare(strict_types=1);

namespace Omnipay\Stapleport;

use Omnipay\Common\Message\AbstractRequest;
use InvalidArgumentException;

final class Request extends AbstractRequest
{
    use Options;

    private bool $verify = false;

    public function complete(): void
    {
        $this->verify = true;
    }

    public function getData()
    {
        $id = $this->getTransactionId();
        $raw = $this->getParameter('amount');
        if (!is_string($id) || !preg_match('/^[\w.:-]{1,128}$/D', $id)
            || !is_string($raw) || !preg_match('/^(0|[1-9]\d{0,7})(\.\d{1,2})?$/D', $raw)
            || !in_array($this->getCurrency(), ['USD','CNY','EUR'], true)
            || trim($raw, '0.') === '' || ($this->verify && !$this->getTransactionReference())) {
            throw new InvalidArgumentException('Expected an order ID, exact positive amount, currency and, for completion, reference.');
        }
        return ['transactionId'=>$id, 'total'=>$this->getAmount(), 'currency'=>$this->getCurrency()];
    }

    public function sendData($data)
    {
        if ($data !== $this->getData()) {
            throw new InvalidArgumentException('Order changed');
        }
        $origin = $this->getParameter('origin');
        $test = $this->getParameter('testMode');
        if (!is_bool($test) || !is_string($origin) || !(preg_match('~^https://[a-z0-9.-]+(:\d{1,5})?$~iD', $origin)
            || ($test && preg_match('~^http://127\.0\.0\.1:\d{1,5}$~D', $origin)))) {
            throw new InvalidArgumentException('Expected a boolean testMode and a fixed checkout origin');
        }
        $store = new Store($this->getParameter('database'), $this->getParameter('treasury'), $test);
        $order = $store->order($data, $this->verify ? $this->getTransactionReference() : null);
        $result = ['transactionId'=>$data['transactionId'], 'id'=>$order['invoice']['id']];
        if ($this->verify) {
            $result['state'] = $store->status($order);
        } else {
            $result['state'] = $order['state'];
            if (in_array($result['state'], ['pending','confirming'], true)) {
                $result['url'] = $origin.'/pay/checkout/'.$order['key'].'/';
            } else {
                $result['state'] = 'existing';
            }
        }
        return $this->response = new Response($this, $result);
    }
}
