<?php

declare(strict_types=1);

namespace GoldenMarket\SyliusCmcicPlugin\Cmcic;

use Sylius\Component\Payment\Model\PaymentInterface;
use Sylius\Component\Payment\Model\PaymentMethodInterface;
use Sylius\Component\Payment\Resolver\PaymentMethodsResolverInterface;
use Symfony\Component\DependencyInjection\Attribute\AsDecorator;

/** The card is offered nowhere until its contract is typed in the admin. */
#[AsDecorator('sylius.resolver.payment_methods')]
final class CmcicMethodsResolver implements PaymentMethodsResolverInterface
{
    public function __construct(
        private readonly PaymentMethodsResolverInterface $inner,
    ) {
    }

    /** @return PaymentMethodInterface[] */
    public function getSupportedMethods(PaymentInterface $subject): array
    {
        return array_values(array_filter(
            $this->inner->getSupportedMethods($subject),
            static fn (PaymentMethodInterface $method): bool => !CmcicConfig::isCard($method) || CmcicConfig::fromMethod($method)->isConfigured(),
        ));
    }

    public function supports(PaymentInterface $subject): bool
    {
        return $this->inner->supports($subject);
    }
}
