<?php

declare(strict_types=1);

namespace GoldenMarket\SyliusCmcicPlugin\CommandHandler;

use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use GoldenMarket\SyliusCmcicPlugin\Cmcic\CmcicConfig;
use GoldenMarket\SyliusCmcicPlugin\Cmcic\CmcicForm;
use GoldenMarket\SyliusCmcicPlugin\Cmcic\CmcicSeal;
use GoldenMarket\SyliusCmcicPlugin\Command\NotifyPaymentRequest;
use GoldenMarket\SyliusCmcicPlugin\Notify\NotificationData;
use Psr\Log\LoggerInterface;
use Sylius\Abstraction\StateMachine\StateMachineInterface;
use Sylius\Bundle\PaymentBundle\Provider\PaymentRequestProviderInterface;
use Sylius\Component\Core\Model\PaymentInterface;
use Sylius\Component\Core\Model\PaymentMethodInterface;
use Sylius\Component\Payment\Model\PaymentRequestInterface;
use Sylius\Component\Payment\PaymentRequestTransitions;
use Sylius\Component\Payment\PaymentTransitions;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

/**
 * What Monetico's server says of a payment: the only thing that marks a card payment as paid. The
 * bus runs it in one transaction.
 */
#[AsMessageHandler(bus: 'sylius.payment_request.command_bus')]
final class NotifyPaymentRequestHandler
{
    private const PAID = 'paiement';

    /** A payment made on the test platform. */
    private const PAID_TEST = 'payetest';

    public function __construct(
        private readonly PaymentRequestProviderInterface $paymentRequestProvider,
        private readonly NotificationData $notificationData,
        private readonly CmcicSeal $seal,
        private readonly EntityManagerInterface $entityManager,
        private readonly StateMachineInterface $stateMachine,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function __invoke(NotifyPaymentRequest $command): void
    {
        $notification = $this->paymentRequestProvider->provide($command);
        /** @var array{http_request?: array{request?: array<string, mixed>}} $payload */
        $payload = $notification->getPayload() ?? [];
        $data = array_filter($payload['http_request']['request'] ?? [], is_string(...));
        $payment = $notification->getPayment();
        $method = $notification->getMethod();
        if (!$payment instanceof PaymentInterface || !$method instanceof PaymentMethodInterface) {
            throw new \RuntimeException('Notification without a payment or a method.');
        }

        // Checked again here: another notify provider could have taken the request first.
        $config = CmcicConfig::fromMethod($method);
        if (!$this->seal->isSealed($data, $config) || ($data['TPE'] ?? '') !== $config->tpe || CmcicForm::reference($payment) !== ($data['reference'] ?? '')) {
            $this->logger->error('CM-CIC notification rejected: check the contract of the card method.', ['reference' => substr($data['reference'] ?? '', 0, 12)]);
            $this->finish($notification, PaymentRequestTransitions::TRANSITION_FAIL);
            $notification->setResponseData(['rejected' => true]);

            return;
        }

        $code = strtolower($data['code-retour'] ?? '');
        $context = ['reference' => $data['reference'] ?? '', 'code' => $code];
        // Anyone can send a signed form to the test platform: it pays nothing in production.
        if (self::PAID !== $code && !(self::PAID_TEST === $code && !$config->isProduction())) {
            // A refusal closes nothing: the customer can try another card on Monetico's page.
            // "error" so that production logs, which keep little below it, keep the refusals.
            $this->logger->error('CM-CIC payment not accepted.', $context + ['reason' => $data['motifrefus'] ?? '']);
            $this->finish($notification, PaymentRequestTransitions::TRANSITION_FAIL);

            return;
        }

        $this->entityManager->refresh($payment, LockMode::PESSIMISTIC_WRITE);
        if (PaymentInterface::STATE_COMPLETED === $payment->getState()) {
            // The same notification again is normal; money taken on top of another payment is not.
            $recorded = $payment->getDetails()['cmcic'] ?? null;
            if (!is_array($recorded) || ($recorded['numauto'] ?? null) !== ($data['numauto'] ?? '')) {
                $this->logger->critical('CM-CIC took money for a payment already completed: check it by hand.', $context);
            }
            $this->finish($notification, PaymentRequestTransitions::TRANSITION_COMPLETE);

            return;
        }
        if (CmcicForm::amount($payment) !== ($data['montant'] ?? '') || !$this->stateMachine->can($payment, PaymentTransitions::GRAPH, PaymentTransitions::TRANSITION_COMPLETE)) {
            $this->logger->critical('CM-CIC took money that the order does not expect: check it by hand.', $context + ['montant' => $data['montant'] ?? '']);
            $this->finish($notification, PaymentRequestTransitions::TRANSITION_FAIL);

            return;
        }

        // The customer chose another method after Monetico's page was opened: it was the card.
        if ($method !== $payment->getMethod()) {
            $this->logger->warning('CM-CIC paid a payment whose method had changed: the card is recorded.', $context);
            $payment->setMethod($method);
        }
        $payment->setDetails(['cmcic' => ['numauto' => $data['numauto'] ?? ''] + array_intersect_key($data, array_flip(['reference', 'montant', 'code-retour', 'date']))]);
        $this->stateMachine->apply($payment, PaymentTransitions::GRAPH, PaymentTransitions::TRANSITION_COMPLETE);
        // Read by the response, which announces the payment once it is saved.
        $notification->setResponseData(['completed' => true]);
        $this->finish($notification, PaymentRequestTransitions::TRANSITION_COMPLETE);

        $capture = $this->notificationData->captureRequest($data['texte-libre'] ?? '');
        if (null !== $capture) {
            $this->finish($capture, PaymentRequestTransitions::TRANSITION_COMPLETE);
        }
    }

    private function finish(PaymentRequestInterface $paymentRequest, string $transition): void
    {
        if ($this->stateMachine->can($paymentRequest, PaymentRequestTransitions::GRAPH, $transition)) {
            $this->stateMachine->apply($paymentRequest, PaymentRequestTransitions::GRAPH, $transition);
        }
    }
}
