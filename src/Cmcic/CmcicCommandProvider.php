<?php

declare(strict_types=1);

namespace GoldenMarket\SyliusCmcicPlugin\Cmcic;

use Sylius\Bundle\PaymentBundle\CommandProvider\PaymentRequestCommandProviderInterface;
use Sylius\Component\Payment\Model\PaymentRequestInterface;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

#[AutoconfigureTag('sylius.payment_request.command_provider', ['gateway_factory' => CmcicConfig::GATEWAY])]
final class CmcicCommandProvider implements PaymentRequestCommandProviderInterface
{
    public function supports(PaymentRequestInterface $paymentRequest): bool
    {
        return true;
    }

    public function provide(PaymentRequestInterface $paymentRequest): object
    {
        return new CmcicRequest($paymentRequest->getHash()?->toRfc4122());
    }
}
