<?php

declare(strict_types=1);

namespace GoldenMarket\SyliusCmcicPlugin\Provider;

use GoldenMarket\SyliusCmcicPlugin\Cmcic\CmcicConfig;
use GoldenMarket\SyliusCmcicPlugin\Cmcic\CmcicForm;
use GoldenMarket\SyliusCmcicPlugin\Cmcic\CmcicSeal;
use GoldenMarket\SyliusCmcicPlugin\Notify\NotificationData;
use GoldenMarket\SyliusCmcicPlugin\Notify\NotificationRejected;
use Psr\Log\LoggerInterface;
use Sylius\Bundle\PaymentBundle\Provider\NotifyPaymentProviderInterface;
use Sylius\Component\Core\Model\PaymentInterface;
use Sylius\Component\Payment\Model\PaymentMethodInterface;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;
use Symfony\Component\HttpFoundation\Request;

/**
 * Finds the payment of a notification received on `/payment-methods/{code}`, once its seal is
 * checked with the contract of that method: nothing is written for an unsigned request.
 */
#[AutoconfigureTag('sylius.payment_request.payment_notify_provider', ['priority' => 100])]
final class NotifyPaymentProvider implements NotifyPaymentProviderInterface
{
    public function __construct(
        private readonly CmcicSeal $seal,
        private readonly NotificationData $data,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function supports(Request $request, PaymentMethodInterface $paymentMethod): bool
    {
        return CmcicConfig::isCard($paymentMethod);
    }

    public function getPayment(Request $request, PaymentMethodInterface $paymentMethod): PaymentInterface
    {
        $data = array_filter($request->request->all(), is_string(...));
        $config = CmcicConfig::fromMethod($paymentMethod);
        if (!$request->isMethod('POST') || !$this->seal->isSealed($data, $config) || ($data['TPE'] ?? '') !== $config->tpe) {
            $this->reject('CM-CIC notification rejected: check the contract of the card method.', $data);
        }
        $payment = $this->data->captureRequest($data['texte-libre'] ?? '')?->getPayment();
        if (!$payment instanceof PaymentInterface || CmcicForm::reference($payment) !== ($data['reference'] ?? '')) {
            $this->reject('CM-CIC notification for an unknown payment.', $data);
        }

        return $payment;
    }

    /** @param array<string, string> $data */
    private function reject(string $message, array $data): never
    {
        // Money may have been taken: it must not stay silent.
        $this->logger->error($message, ['reference' => substr($data['reference'] ?? '', 0, 12), 'code' => substr($data['code-retour'] ?? '', 0, 20)]);

        throw new NotificationRejected($message);
    }
}
