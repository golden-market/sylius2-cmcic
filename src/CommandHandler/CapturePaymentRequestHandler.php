<?php

declare(strict_types=1);

namespace GoldenMarket\SyliusCmcicPlugin\CommandHandler;

use GoldenMarket\SyliusCmcicPlugin\Cmcic\CmcicConfig;
use GoldenMarket\SyliusCmcicPlugin\Cmcic\CmcicForm;
use GoldenMarket\SyliusCmcicPlugin\Command\CapturePaymentRequest;
use Sylius\Abstraction\StateMachine\StateMachineInterface;
use Sylius\Bundle\PaymentBundle\Provider\PaymentRequestProviderInterface;
use Sylius\Component\Core\Model\OrderInterface;
use Sylius\Component\Core\Model\PaymentInterface;
use Sylius\Component\Core\Model\PaymentMethodInterface;
use Sylius\Component\Payment\Model\PaymentRequestInterface;
use Sylius\Component\Payment\PaymentRequestTransitions;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Puts the signed form in the response data of the request: the shop renders it, a headless shop
 * reads it from the API and posts it itself.
 */
#[AsMessageHandler(bus: 'sylius.payment_request.command_bus')]
final class CapturePaymentRequestHandler
{
    public function __construct(
        private readonly PaymentRequestProviderInterface $paymentRequestProvider,
        private readonly CmcicForm $form,
        private readonly UrlGeneratorInterface $urlGenerator,
        private readonly StateMachineInterface $stateMachine,
    ) {
    }

    public function __invoke(CapturePaymentRequest $command): void
    {
        $paymentRequest = $this->paymentRequestProvider->provide($command);
        $payment = $paymentRequest->getPayment();
        $method = $paymentRequest->getMethod();
        $config = CmcicConfig::fromMethod($method instanceof PaymentMethodInterface ? $method : null);

        // An old address must not take money: cancelled order, or another method chosen since.
        $order = $payment instanceof PaymentInterface ? $payment->getOrder() : null;
        if (!$payment instanceof PaymentInterface || !$order instanceof OrderInterface
            || PaymentInterface::STATE_NEW !== $payment->getState() || $method !== $payment->getMethod() || !$config->isConfigured()) {
            $paymentRequest->setResponseData([]);

            return;
        }

        $hash = (string) $command->getHash();
        $returnUrl = $this->urlGenerator->generate(
            'sylius_shop_order_after_pay',
            ['hash' => $hash, '_locale' => (string) $order->getLocaleCode()],
            UrlGeneratorInterface::ABSOLUTE_URL,
        );
        $paymentRequest->setResponseData([
            'url' => $config->paymentUrl(),
            'fields' => $this->form->fields($payment, $config, $returnUrl, $hash, new \DateTimeImmutable()),
        ]);

        if ($this->stateMachine->can($paymentRequest, PaymentRequestTransitions::GRAPH, PaymentRequestTransitions::TRANSITION_PROCESS)) {
            $this->stateMachine->apply($paymentRequest, PaymentRequestTransitions::GRAPH, PaymentRequestTransitions::TRANSITION_PROCESS);
        }
    }
}
