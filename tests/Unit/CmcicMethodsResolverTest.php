<?php

declare(strict_types=1);

namespace Tests\GoldenMarket\SyliusCmcicPlugin\Unit;

use GoldenMarket\SyliusCmcicPlugin\Cmcic\CmcicConfig;
use GoldenMarket\SyliusCmcicPlugin\Cmcic\CmcicMethodsResolver;
use PHPUnit\Framework\TestCase;
use Sylius\Bundle\PayumBundle\Model\GatewayConfigInterface;
use Sylius\Component\Payment\Model\PaymentInterface;
use Sylius\Component\Payment\Model\PaymentMethodInterface;
use Sylius\Component\Payment\Resolver\PaymentMethodsResolverInterface;

final class CmcicMethodsResolverTest extends TestCase
{
    public function testTheCardIsHiddenWithoutKeys(): void
    {
        $gateway = $this->createStub(GatewayConfigInterface::class);
        $gateway->method('getFactoryName')->willReturn('cmcic');
        $card = $this->createStub(PaymentMethodInterface::class);
        $card->method('getGatewayConfig')->willReturn($gateway);
        $cheque = $this->createStub(PaymentMethodInterface::class);
        $inner = $this->createStub(PaymentMethodsResolverInterface::class);
        $inner->method('getSupportedMethods')->willReturn([$card, $cheque]);
        $payment = $this->createStub(PaymentInterface::class);

        $without = new CmcicMethodsResolver($inner, new CmcicConfig('', '', '', 'test'));
        $with = new CmcicMethodsResolver($inner, new CmcicConfig('1', 's', '0123456789ABCDEF0123456789ABCDEF01234567', 'test'));

        self::assertSame([$cheque], $without->getSupportedMethods($payment));
        self::assertSame([$card, $cheque], $with->getSupportedMethods($payment));
    }
}
