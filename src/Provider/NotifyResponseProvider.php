<?php

declare(strict_types=1);

namespace GoldenMarket\SyliusCmcicPlugin\Provider;

use GoldenMarket\SyliusCmcicPlugin\Cmcic\CardPaymentCompleted;
use GoldenMarket\SyliusCmcicPlugin\Cmcic\CmcicConfig;
use Psr\EventDispatcher\EventDispatcherInterface;
use Sylius\Bundle\PaymentBundle\Provider\NotifyResponseProviderInterface;
use Sylius\Component\Core\Model\PaymentInterface;
use Sylius\Component\Payment\Model\PaymentRequestInterface;
use Symfony\Component\DependencyInjection\Attribute\AsDecorator;
use Symfony\Component\HttpFoundation\Response;

/** Monetico expects its own acknowledgement; other gateways keep the Sylius one. */
#[AsDecorator('sylius.provider.payment_request.notify_response')]
final class NotifyResponseProvider implements NotifyResponseProviderInterface
{
    public function __construct(
        private readonly NotifyResponseProviderInterface $inner,
        private readonly EventDispatcherInterface $eventDispatcher,
    ) {
    }

    public function provide(PaymentRequestInterface $paymentRequest): Response
    {
        if (CmcicConfig::GATEWAY !== $paymentRequest->getMethod()->getGatewayConfig()?->getFactoryName()) {
            return $this->inner->provide($paymentRequest);
        }

        // The command has run and its transaction is committed: the payment can be announced.
        $payment = $paymentRequest->getPayment();
        if (true === ($paymentRequest->getResponseData()['completed'] ?? false) && $payment instanceof PaymentInterface) {
            $this->eventDispatcher->dispatch(new CardPaymentCompleted($payment));
        }

        $code = true === ($paymentRequest->getResponseData()['rejected'] ?? false) ? 1 : 0;

        return new Response(sprintf("version=2\ncdr=%d\n", $code), Response::HTTP_OK, ['Content-Type' => 'text/plain']);
    }
}
