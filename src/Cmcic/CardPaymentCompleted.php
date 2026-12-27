<?php

declare(strict_types=1);

namespace GoldenMarket\SyliusCmcicPlugin\Cmcic;

use Sylius\Component\Core\Model\PaymentInterface;

/**
 * Dispatched once a card payment is saved as completed. A card payment does not go through the
 * admin's resource controller, so `sylius.payment.post_complete` is not fired for it.
 */
final class CardPaymentCompleted
{
    public function __construct(public readonly PaymentInterface $payment)
    {
    }
}
