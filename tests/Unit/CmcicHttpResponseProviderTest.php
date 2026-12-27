<?php

declare(strict_types=1);

namespace Tests\GoldenMarket\SyliusCmcicPlugin\Unit;

use GoldenMarket\SyliusCmcicPlugin\Cmcic\CmcicConfig;
use GoldenMarket\SyliusCmcicPlugin\Cmcic\CmcicForm;
use GoldenMarket\SyliusCmcicPlugin\Cmcic\CmcicHttpResponseProvider;
use GoldenMarket\SyliusCmcicPlugin\Cmcic\CmcicSeal;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Sylius\Bundle\PayumBundle\Model\GatewayConfigInterface;
use Sylius\Component\Core\Model\PaymentInterface;
use Sylius\Component\Core\Model\PaymentMethodInterface;
use Sylius\Component\Payment\Model\PaymentRequestInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Twig\Environment;

final class CmcicHttpResponseProviderTest extends TestCase
{
    /** @return iterable<string, array{string, string, string, bool}> */
    public static function requests(): iterable
    {
        yield 'open card payment' => ['new', 'new', 'cmcic', true];
        yield 'cancelled request' => ['cancelled', 'new', 'cmcic', false];
        yield 'cancelled payment' => ['new', 'cancelled', 'cmcic', false];
        yield 'completed payment' => ['new', 'completed', 'cmcic', false];
        yield 'cheque chosen since' => ['new', 'new', 'offline', false];
    }

    #[DataProvider('requests')]
    public function testOnlyAnOpenCardPaymentGetsAForm(string $requestState, string $paymentState, string $factory, bool $supported): void
    {
        $gateway = $this->createStub(GatewayConfigInterface::class);
        $gateway->method('getFactoryName')->willReturn($factory);
        $method = $this->createStub(PaymentMethodInterface::class);
        $method->method('getGatewayConfig')->willReturn($gateway);
        $payment = $this->createStub(PaymentInterface::class);
        $payment->method('getState')->willReturn($paymentState);
        $payment->method('getMethod')->willReturn($method);
        $request = $this->createStub(PaymentRequestInterface::class);
        $request->method('getAction')->willReturn('capture');
        $request->method('getState')->willReturn($requestState);
        $request->method('getPayment')->willReturn($payment);

        $config = new CmcicConfig('1', 's', '0123456789ABCDEF0123456789ABCDEF01234567', 'test');
        $provider = new CmcicHttpResponseProvider($config, new CmcicForm($config, new CmcicSeal($config)), $this->createStub(UrlGeneratorInterface::class), $this->createStub(Environment::class));

        self::assertSame($supported, $provider->supports(new Request(), $request));
    }
}
