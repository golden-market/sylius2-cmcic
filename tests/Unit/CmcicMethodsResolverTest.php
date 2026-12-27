<?php

declare(strict_types=1);

namespace Tests\GoldenMarket\SyliusCmcicPlugin\Unit;

use GoldenMarket\SyliusCmcicPlugin\Cmcic\CmcicMethodsResolver;
use PHPUnit\Framework\TestCase;
use Sylius\Component\Payment\Model\GatewayConfigInterface;
use Sylius\Component\Payment\Model\PaymentInterface;
use Sylius\Component\Payment\Model\PaymentMethodInterface;
use Sylius\Component\Payment\Resolver\PaymentMethodsResolverInterface;

final class CmcicMethodsResolverTest extends TestCase
{
    public function testTheCardIsHiddenUntilItsContractIsTyped(): void
    {
        $typed = $this->card(['tpe' => '1', 'company' => 's', 'key' => '0123456789ABCDEF0123456789ABCDEF01234567', 'mode' => 'test']);
        $empty = $this->card([]);
        $cheque = $this->createStub(PaymentMethodInterface::class);
        $inner = $this->createStub(PaymentMethodsResolverInterface::class);
        $inner->method('getSupportedMethods')->willReturn([$empty, $typed, $cheque]);

        self::assertSame([$typed, $cheque], (new CmcicMethodsResolver($inner))->getSupportedMethods($this->createStub(PaymentInterface::class)));
    }

    /** @param array<string, string> $config */
    private function card(array $config): PaymentMethodInterface
    {
        $gateway = $this->createStub(GatewayConfigInterface::class);
        $gateway->method('getFactoryName')->willReturn('cmcic');
        $gateway->method('getConfig')->willReturn($config);
        $method = $this->createStub(PaymentMethodInterface::class);
        $method->method('getGatewayConfig')->willReturn($gateway);

        return $method;
    }
}
