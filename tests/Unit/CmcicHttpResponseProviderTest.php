<?php

declare(strict_types=1);

namespace Tests\GoldenMarket\SyliusCmcicPlugin\Unit;

use GoldenMarket\SyliusCmcicPlugin\Cmcic\CmcicForm;
use GoldenMarket\SyliusCmcicPlugin\Cmcic\CmcicHttpResponseProvider;
use GoldenMarket\SyliusCmcicPlugin\Cmcic\CmcicSeal;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Sylius\Component\Payment\Model\GatewayConfigInterface;
use Sylius\Component\Core\Model\PaymentInterface;
use Sylius\Component\Payment\Model\PaymentMethodInterface;
use Sylius\Component\Payment\Model\PaymentRequestInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Twig\Environment;

final class CmcicHttpResponseProviderTest extends TestCase
{
    /** @return iterable<string, array{0: string, 1: string, 2: string, 3: bool, 4?: bool}> */
    public static function requests(): iterable
    {
        yield 'open card payment' => ['new', 'new', 'cmcic', true];
        yield 'cancelled request' => ['cancelled', 'new', 'cmcic', false];
        yield 'cancelled payment' => ['new', 'cancelled', 'cmcic', false];
        yield 'completed payment' => ['new', 'completed', 'cmcic', false];
        yield 'cheque chosen since' => ['new', 'new', 'offline', false];
        yield 'another card contract chosen since' => ['new', 'new', 'cmcic', false, true];
    }

    #[DataProvider('requests')]
    public function testOnlyAnOpenCardPaymentGetsAForm(string $requestState, string $paymentState, string $factory, bool $supported, bool $otherContract = false): void
    {
        $gateway = $this->createStub(GatewayConfigInterface::class);
        $gateway->method('getFactoryName')->willReturn($factory);
        $gateway->method('getConfig')->willReturn(['tpe' => '1', 'company' => 's', 'key' => '0123456789ABCDEF0123456789ABCDEF01234567', 'mode' => 'test']);
        $method = $this->createStub(PaymentMethodInterface::class);
        $method->method('getGatewayConfig')->willReturn($gateway);
        $payment = $this->createStub(PaymentInterface::class);
        $payment->method('getState')->willReturn($paymentState);
        $payment->method('getMethod')->willReturn($method);
        $request = $this->createStub(PaymentRequestInterface::class);
        $request->method('getAction')->willReturn('capture');
        $request->method('getState')->willReturn($requestState);
        $request->method('getPayment')->willReturn($payment);
        $request->method('getMethod')->willReturn($otherContract ? $this->createStub(PaymentMethodInterface::class) : $method);

        $provider = new CmcicHttpResponseProvider(new CmcicForm(new CmcicSeal()), $this->createStub(UrlGeneratorInterface::class), $this->createStub(Environment::class));

        self::assertSame($supported, $provider->supports(new Request(), $request));
    }
}
