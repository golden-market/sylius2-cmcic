<?php

declare(strict_types=1);

namespace GoldenMarket\SyliusCmcicPlugin\Provider;

use GoldenMarket\SyliusCmcicPlugin\Cmcic\CmcicConfig;
use Sylius\Bundle\PaymentBundle\Provider\HttpResponseProviderInterface;
use Sylius\Component\Payment\Model\PaymentInterface;
use Sylius\Component\Payment\Model\PaymentRequestInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Twig\Environment;

/** Sends the customer to Monetico with the form prepared by the capture handler. */
final class CaptureHttpResponseProvider implements HttpResponseProviderInterface
{
    public function __construct(private readonly Environment $twig)
    {
    }

    public function supports(Request $request, PaymentRequestInterface $paymentRequest): bool
    {
        $payment = $paymentRequest->getPayment();

        return isset($paymentRequest->getResponseData()['url'])
            && in_array($paymentRequest->getState(), [PaymentRequestInterface::STATE_NEW, PaymentRequestInterface::STATE_PROCESSING], true)
            && PaymentInterface::STATE_NEW === $payment->getState()
            && CmcicConfig::GATEWAY === $payment->getMethod()?->getGatewayConfig()?->getFactoryName();
    }

    public function getResponse(Request $request, PaymentRequestInterface $paymentRequest): Response
    {
        $data = $paymentRequest->getResponseData();

        return new Response($this->twig->render('@GoldenMarketSyliusCmcicPlugin/payment/redirect.html.twig', [
            'url' => $data['url'] ?? '',
            'fields' => $data['fields'] ?? [],
        ]));
    }
}
