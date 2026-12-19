<?php
declare(strict_types=1);

namespace Omnipay\Stapleport;

use Omnipay\Common\AbstractGateway;

final class Gateway extends AbstractGateway
{
    use Options;

    public function getName()
    {
        return 'Stapleport';
    }

    public function getDefaultParameters()
    {
        return ['testMode'=>true, 'database'=>'', 'treasury'=>'', 'origin'=>''];
    }

    public function purchase(array $parameters = [])
    {
        return $this->createRequest(Request::class, $parameters);
    }

    public function completePurchase(array $parameters = [])
    {
        $request = $this->createRequest(Request::class, $parameters);
        $request->complete();
        return $request;
    }
}
