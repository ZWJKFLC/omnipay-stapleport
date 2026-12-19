<?php
declare(strict_types=1);

namespace Omnipay\Stapleport;

trait Options
{
    public function setDatabase($value)
    {
        return $this->setParameter('database', $value);
    }

    public function setTreasury($value)
    {
        return $this->setParameter('treasury', $value);
    }

    public function setOrigin($value)
    {
        return $this->setParameter('origin', $value);
    }
}
