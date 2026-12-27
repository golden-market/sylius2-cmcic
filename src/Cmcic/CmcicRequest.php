<?php

declare(strict_types=1);

namespace GoldenMarket\SyliusCmcicPlugin\Cmcic;

use Sylius\Bundle\PaymentBundle\Command\PaymentRequestHashAwareInterface;
use Sylius\Bundle\PaymentBundle\Command\PaymentRequestHashAwareTrait;

/** Sylius asks for a command per payment request; a card payment has nothing to prepare. */
final class CmcicRequest implements PaymentRequestHashAwareInterface
{
    use PaymentRequestHashAwareTrait;

    public function __construct(?string $hash)
    {
        $this->hash = $hash;
    }
}
