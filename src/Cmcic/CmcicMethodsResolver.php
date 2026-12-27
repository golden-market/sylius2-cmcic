<?php

declare(strict_types=1);

namespace GoldenMarket\SyliusCmcicPlugin\Cmcic;

use Sylius\Component\Payment\Model\PaymentInterface;
use Sylius\Component\Payment\Model\PaymentMethodInterface;
use Sylius\Component\Payment\Resolver\PaymentMethodsResolverInterface;
use Symfony\Component\DependencyInjection\Attribute\AsDecorator;

/** The card is offered nowhere until the Monetico keys are set. */
#[AsDecorator('sylius.resolver.payment_methods')]
final class CmcicMethodsResolver implements PaymentMethodsResolverInterface
{
    public function __construct(
        private readonly PaymentMethodsResolverInterface $inner,
        private readonly CmcicConfig $config,
    ) {
    }

    /** @return PaymentMethodInterface[] */
    public function getSupportedMethods(PaymentInterface $subject): array
    {
        $methods = $this->inner->getSupportedMethods($subject);
        if ($this->config->isConfigured()) {
            return $methods;
        }

        return array_values(array_filter(
            $methods,
            static fn (PaymentMethodInterface $method): bool => CmcicConfig::GATEWAY !== $method->getGatewayConfig()?->getFactoryName(),
        ));
    }

    public function supports(PaymentInterface $subject): bool
    {
        return $this->inner->supports($subject);
    }
}
