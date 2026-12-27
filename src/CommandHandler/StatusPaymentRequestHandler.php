<?php

declare(strict_types=1);

namespace GoldenMarket\SyliusCmcicPlugin\CommandHandler;

use GoldenMarket\SyliusCmcicPlugin\Command\StatusPaymentRequest;
use Sylius\Abstraction\StateMachine\StateMachineInterface;
use Sylius\Bundle\PaymentBundle\Provider\PaymentRequestProviderInterface;
use Sylius\Component\Core\Model\PaymentInterface;
use Sylius\Component\Payment\PaymentRequestTransitions;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

/** Monetico has no status call: the request follows what the notification made of the payment. */
#[AsMessageHandler(bus: 'sylius.payment_request.command_bus')]
final class StatusPaymentRequestHandler
{
    private const TRANSITIONS = [
        PaymentInterface::STATE_COMPLETED => PaymentRequestTransitions::TRANSITION_COMPLETE,
        PaymentInterface::STATE_FAILED => PaymentRequestTransitions::TRANSITION_FAIL,
        PaymentInterface::STATE_CANCELLED => PaymentRequestTransitions::TRANSITION_CANCEL,
    ];

    public function __construct(
        private readonly PaymentRequestProviderInterface $paymentRequestProvider,
        private readonly StateMachineInterface $stateMachine,
    ) {
    }

    public function __invoke(StatusPaymentRequest $command): void
    {
        $paymentRequest = $this->paymentRequestProvider->provide($command);
        $transition = self::TRANSITIONS[(string) $paymentRequest->getPayment()->getState()] ?? null;
        if (null !== $transition && $this->stateMachine->can($paymentRequest, PaymentRequestTransitions::GRAPH, $transition)) {
            $this->stateMachine->apply($paymentRequest, PaymentRequestTransitions::GRAPH, $transition);
        }
    }
}
