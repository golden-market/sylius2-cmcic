<?php

declare(strict_types=1);

namespace GoldenMarket\SyliusCmcicPlugin\Cmcic;

use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Sylius\Abstraction\StateMachine\StateMachineInterface;
use Sylius\Component\Core\Model\PaymentInterface;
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
            $this->logger->info('CM-CIC payment not accepted.', $context + ['reason' => $data['motifrefus'] ?? '']);

            return true;
        }

        $this->entityManager->wrapInTransaction(function () use ($payment, $data, $context): void {
            $this->entityManager->refresh($payment, LockMode::PESSIMISTIC_WRITE);
            if (PaymentInterface::STATE_COMPLETED === $payment->getState()) {
                return;
            }
            if (CmcicForm::amount($payment) !== ($data['montant'] ?? '') || !$this->stateMachine->can($payment, PaymentTransitions::GRAPH, PaymentTransitions::TRANSITION_COMPLETE)) {
                $this->logger->critical('CM-CIC took money that the order does not expect: check it by hand.', $context + ['montant' => $data['montant'] ?? '']);

                return;
            }
            $payment->setDetails(['cmcic' => array_intersect_key($data, array_flip(['reference', 'montant', 'code-retour', 'date', 'numauto']))]);
            $this->stateMachine->apply($payment, PaymentTransitions::GRAPH, PaymentTransitions::TRANSITION_COMPLETE);
        });

        return true;
    }

    private function payment(string $text): ?PaymentInterface
    {
        $decoded = json_decode((string) base64_decode($text, true), true);
        $hash = is_array($decoded) ? ($decoded['hash'] ?? null) : null;
        if (!is_string($hash) || !Uuid::isValid($hash)) {
            return null;
        }
        $payment = $this->paymentRequests->find(Uuid::fromString($hash))?->getPayment();

        return $payment instanceof PaymentInterface ? $payment : null;
    }
}
