<?php

declare(strict_types=1);

namespace GoldenMarket\SyliusCmcicPlugin\Notify;

use Sylius\Component\Payment\Model\PaymentRequestInterface;
use Sylius\Component\Payment\Repository\PaymentRequestRepositoryInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Uid\Uuid;

/** The capture request named in the "texte-libre" field that Monetico sends back. */
final class NotificationData
{
    /** @param PaymentRequestRepositoryInterface<PaymentRequestInterface> $paymentRequests */
    public function __construct(
        #[Autowire(service: 'sylius.repository.payment_request')]
        private readonly PaymentRequestRepositoryInterface $paymentRequests,
    ) {
    }

    public function captureRequest(string $text): ?PaymentRequestInterface
    {
        $decoded = json_decode((string) base64_decode($text, true), true);
        $hash = is_array($decoded) ? ($decoded['hash'] ?? null) : null;
        if (!is_string($hash) || !Uuid::isValid($hash)) {
            return null;
        }

        return $this->paymentRequests->find(Uuid::fromString($hash));
    }
}
