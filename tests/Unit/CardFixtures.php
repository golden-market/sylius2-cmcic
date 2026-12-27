<?php

declare(strict_types=1);

namespace Tests\GoldenMarket\SyliusCmcicPlugin\Unit;

use GoldenMarket\SyliusCmcicPlugin\Cmcic\CmcicConfig;
use Sylius\Component\Core\Model\PaymentMethodInterface;
use Sylius\Component\Payment\Model\GatewayConfigInterface;

trait CardFixtures
{
    /** Not a real key. */
    private const KEY = '0123456789ABCDEF0123456789ABCDEF01234567';

    private function config(string $mode = 'test'): CmcicConfig
    {
        return new CmcicConfig('1234567', 'societe', self::KEY, $mode);
    }

    /** @param array<string, string>|null $contract */
    private function method(?array $contract = null, string $factory = CmcicConfig::GATEWAY): PaymentMethodInterface
    {
        $gateway = $this->createStub(GatewayConfigInterface::class);
        $gateway->method('getFactoryName')->willReturn($factory);
        $gateway->method('getConfig')->willReturn($contract ?? ['tpe' => '1234567', 'company' => 'societe', 'key' => self::KEY, 'mode' => 'test']);
        $method = $this->createStub(PaymentMethodInterface::class);
        $method->method('getGatewayConfig')->willReturn($gateway);

        return $method;
    }
}
