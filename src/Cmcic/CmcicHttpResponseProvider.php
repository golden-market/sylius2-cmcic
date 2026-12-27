<?php

declare(strict_types=1);

namespace GoldenMarket\SyliusCmcicPlugin\Cmcic;

use Sylius\Bundle\PaymentBundle\Provider\HttpResponseProviderInterface;
use Sylius\Component\Core\Model\PaymentInterface;
use Sylius\Component\Payment\Model\PaymentMethodInterface;
use Sylius\Component\Payment\Model\PaymentRequestInterface;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Twig\Environment;

/** Sends the customer to Monetico. The return is left to Sylius, which reads the payment state. */
#[AutoconfigureTag('sylius.payment_request.provider.http_response', ['gateway_factory' => CmcicConfig::GATEWAY])]
final class CmcicHttpResponseProvider implements HttpResponseProviderInterface
{
    public function __construct(
        private readonly CmcicForm $form,
        private readonly UrlGeneratorInterface $urlGenerator,
        private readonly Environment $twig,
    ) {
    }

    public function supports(Request $request, PaymentRequestInterface $paymentRequest): bool
    {
        if (PaymentRequestInterface::ACTION_CAPTURE !== $paymentRequest->getAction()) {
            return false;
        }
        // An old address must not take money: cancelled order, or another method chosen since.
        $payment = $paymentRequest->getPayment();

        return PaymentRequestInterface::STATE_NEW === $paymentRequest->getState()
            && $payment instanceof PaymentInterface
            && PaymentInterface::STATE_NEW === $payment->getState()
            // The notification is checked with the contract of the request's method.
            && $paymentRequest->getMethod() === $payment->getMethod()
            && $this->config($payment)->isConfigured();
    }

    public function getResponse(Request $request, PaymentRequestInterface $paymentRequest): Response
    {
        $payment = $paymentRequest->getPayment();
        if (!$payment instanceof PaymentInterface) {
            throw new \RuntimeException('Payment request without a payment.');
        }
        $config = $this->config($payment);
        $hash = (string) $paymentRequest->getHash()?->toRfc4122();
        $returnUrl = $this->urlGenerator->generate('sylius_shop_order_after_pay', ['hash' => $hash], UrlGeneratorInterface::ABSOLUTE_URL);

        return new Response($this->twig->render('@GoldenMarketSyliusCmcicPlugin/payment/redirect.html.twig', [
            'url' => $config->paymentUrl(),
            'fields' => $this->form->fields($payment, $config, $returnUrl, $hash, new \DateTimeImmutable()),
        ]));
    }

    private function config(PaymentInterface $payment): CmcicConfig
    {
        $method = $payment->getMethod();

        return CmcicConfig::fromMethod($method instanceof PaymentMethodInterface ? $method : null);
    }
}
