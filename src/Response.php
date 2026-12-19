<?php
declare(strict_types=1);

namespace Omnipay\Stapleport;

use Omnipay\Common\Message\AbstractResponse;
use Omnipay\Common\Message\RedirectResponseInterface;

final class Response extends AbstractResponse implements RedirectResponseInterface
{
    public function isSuccessful()
    {
        return $this->getCode() === 'paid';
    }

    public function isPending()
    {
        return in_array($this->getCode(), ['pending', 'confirming'], true);
    }

    public function isRedirect()
    {
        return isset($this->data['url']);
    }

    public function getRedirectUrl()
    {
        return $this->data['url'] ?? null;
    }

    public function getRedirectMethod()
    {
        return 'GET';
    }

    public function getCode()
    {
        return $this->data['state'];
    }

    public function getTransactionId()
    {
        return $this->data['transactionId'];
    }

    public function getTransactionReference()
    {
        return $this->data['id'];
    }
}
