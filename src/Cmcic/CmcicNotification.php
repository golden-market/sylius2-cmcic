<?php

declare(strict_types=1);

namespace GoldenMarket\SyliusCmcicPlugin\Cmcic;

use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Psr\EventDispatcher\EventDispatcherInterface;
use Psr\Log\LoggerInterface;
use Sylius\Abstraction\StateMachine\StateMachineInterface;
use Sylius\Component\Core\Model\PaymentInterface;
use Sylius\Component\Payment\Model\PaymentMethodInterface;
use Sylius\Component\Payment\Model\PaymentRequestInterface;
use Sylius\Component\Payment\PaymentTransitions;
use Sylius\Component\Payment\Repository\PaymentRequestRepositoryInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Uid\Uuid;

/** What Monetico's server says of a payment: the only thing that marks a card payment as paid. */
final class CmcicNotification
{
    private const PAID = 'paiement';

    /** A payment made on the test platform. */
    private const PAID_TEST = 'payetest';

    /** @param PaymentRequestRepositoryInterface<PaymentRequestInterface> $paymentRequests */
    public function __construct(
        private readonly CmcicConfig $config,
        private readonly CmcicSeal $seal,
        private readonly EntityManagerInterface $entityManager,
        #[Autowire(service: 'sylius.repository.payment_request')]
        private readonly PaymentRequestRepositoryInterface $paymentRequests,
        private readonly StateMachineInterface $stateMachine,
        private readonly LoggerInterface $logger,
        private readonly EventDispatcherInterface $eventDispatcher,
    ) {
    }

    /**
     * @param array<string, string> $data
     *
     * @return bool false when the data was not signed by Monetico
     */
    public function receive(array $data): bool
    {
        if (!$this->seal->isSealed($data) || ($data['TPE'] ?? '') !== $this->config->tpe) {
            // Money may have been taken: a wrong key or terminal number must not stay silent.
            $this->logger->error('CM-CIC notification rejected: check MONETICO_TPE and MONETICO_KEY.', ['reference' => substr($data['reference'] ?? '', 0, 12)]);

            return false;
        }

        $code = strtolower($data['code-retour'] ?? '');
        $context = ['reference' => $data['reference'] ?? '', 'code' => $code];
        $payment = $this->payment($data['texte-libre'] ?? '');
        if (null === $payment || CmcicForm::reference($payment) !== ($data['reference'] ?? '')) {
            $this->logger->critical('CM-CIC notification for an unknown payment.', $context);

            return true;
        }
        // Anyone can send a signed form to the test platform: it pays nothing in production.
        if (self::PAID !== $code && !(self::PAID_TEST === $code && !$this->config->isProduction())) {
            // A refusal closes nothing: the customer can try another card on Monetico's page.
            // "error" so that production logs, which keep little below it, keep the refusals.
            $this->logger->error('CM-CIC payment not accepted.', $context + ['reason' => $data['motifrefus'] ?? '']);

            return true;
        }

        $request = $this->paymentRequest($data['texte-libre'] ?? '');
        $completed = $this->entityManager->wrapInTransaction(function () use ($payment, $request, $data, $context): bool {
            $this->entityManager->refresh($payment, LockMode::PESSIMISTIC_WRITE);
            if (PaymentInterface::STATE_COMPLETED === $payment->getState()) {
                // The same notification again is normal; money taken on top of another payment is not.
                $recorded = $payment->getDetails()['cmcic'] ?? null;
                if (!is_array($recorded) || ($recorded['numauto'] ?? null) !== ($data['numauto'] ?? '')) {
                    $this->logger->critical('CM-CIC took money for a payment already completed: check it by hand.', $context);
                }

                return false;
            }
            if (CmcicForm::amount($payment) !== ($data['montant'] ?? '') || !$this->stateMachine->can($payment, PaymentTransitions::GRAPH, PaymentTransitions::TRANSITION_COMPLETE)) {
                $this->logger->critical('CM-CIC took money that the order does not expect: check it by hand.', $context + ['montant' => $data['montant'] ?? '']);

                return false;
            }
            // The customer chose another method after Monetico's page was opened: it was the card.
            $method = $request?->getMethod();
            if ($method instanceof PaymentMethodInterface && $method !== $payment->getMethod()) {
                $this->logger->warning('CM-CIC paid a payment whose method had changed: the card is recorded.', $context);
                $payment->setMethod($method);
            }
            $payment->setDetails(['cmcic' => ['numauto' => $data['numauto'] ?? ''] + array_intersect_key($data, array_flip(['reference', 'montant', 'code-retour', 'date']))]);
            $this->stateMachine->apply($payment, PaymentTransitions::GRAPH, PaymentTransitions::TRANSITION_COMPLETE);

            return true;
        });
        // Once saved, so that an e-mail never announces a payment that was rolled back.
        if ($completed) {
            $this->eventDispatcher->dispatch(new CardPaymentCompleted($payment));
        }

        return true;
    }

    private function payment(string $text): ?PaymentInterface
    {
        $payment = $this->paymentRequest($text)?->getPayment();

        return $payment instanceof PaymentInterface ? $payment : null;
    }

    private function paymentRequest(string $text): ?PaymentRequestInterface
    {
        $decoded = json_decode((string) base64_decode($text, true), true);
        $hash = is_array($decoded) ? ($decoded['hash'] ?? null) : null;
        if (!is_string($hash) || !Uuid::isValid($hash)) {
            return null;
        }

        return $this->paymentRequests->find(Uuid::fromString($hash));
    }
}
