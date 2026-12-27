<?php

declare(strict_types=1);

namespace Tests\GoldenMarket\SyliusCmcicPlugin\Unit;

use GoldenMarket\SyliusCmcicPlugin\Cmcic\CmcicConfig;
use GoldenMarket\SyliusCmcicPlugin\Cmcic\CmcicForm;
use GoldenMarket\SyliusCmcicPlugin\Cmcic\CmcicGatewayType;
use GoldenMarket\SyliusCmcicPlugin\Cmcic\CmcicSeal;
use PHPUnit\Framework\TestCase;
use Sylius\Component\Core\Model\PaymentInterface;
use Symfony\Component\Validator\Context\ExecutionContextInterface;
use Symfony\Component\Validator\Violation\ConstraintViolationBuilderInterface;

final class CmcicTest extends TestCase
{
    /** Not a real key. */
    private const KEY = '0123456789ABCDEF0123456789ABCDEF01234567';

    public function testTheCardNeedsTheThreeValues(): void
    {
        self::assertTrue($this->config()->isConfigured());
        self::assertFalse((new CmcicConfig('1234567', 'societe', '', 'test'))->isConfigured());
        self::assertFalse((new CmcicConfig('', 'societe', self::KEY, 'test'))->isConfigured());
    }

    public function testAMistypedModeOrKeyOffersNoCard(): void
    {
        self::assertFalse((new CmcicConfig('1', 's', self::KEY, 'Production'))->isConfigured());
        self::assertFalse((new CmcicConfig('1', 's', str_repeat('z', 40), 'test'))->isConfigured());
    }

    public function testTheAdminFormRefusesAKeyThatIsNotOne(): void
    {
        $context = $this->createMock(ExecutionContextInterface::class);
        $context->expects(self::once())->method('buildViolation')->willReturn($this->createStub(ConstraintViolationBuilderInterface::class));

        CmcicGatewayType::checkKey(self::KEY, $context);
        CmcicGatewayType::checkKey('', $context);
        CmcicGatewayType::checkKey('too short', $context);
    }

    public function testOnlyTheWordProductionLeavesTheTestPlatform(): void
    {
        self::assertStringContainsString('/test/', (new CmcicConfig('1', 's', self::KEY, 'prod'))->paymentUrl());
        self::assertStringNotContainsString('/test/', (new CmcicConfig('1', 's', self::KEY, 'production'))->paymentUrl());
    }

    public function testASealHoldsForTheSameFieldsOnly(): void
    {
        $seal = new CmcicSeal();
        $fields = ['montant' => '12.00EUR', 'TPE' => '1234567'];
        $fields['MAC'] = strtoupper($seal->seal($fields, $this->config()));

        self::assertTrue($seal->isSealed($fields, $this->config()));
        self::assertFalse($seal->isSealed(['montant' => '1.00EUR'] + $fields, $this->config()));
        self::assertFalse($seal->isSealed(['TPE' => '1234567'], $this->config()));
    }

    /** The last two characters of the key are recoded: "67" stays, the fields are sorted by name. */
    public function testTheSealIsAnHmacOfTheSortedFields(): void
    {
        $seal = new CmcicSeal();

        self::assertSame(
            hash_hmac('sha1', 'TPE=1*montant=2', (string) hex2bin(self::KEY)),
            $seal->seal(['montant' => '2', 'TPE' => '1'], $this->config()),
        );
    }

    public function testAmountAndReference(): void
    {
        $payment = $this->createStub(PaymentInterface::class);
        $payment->method('getAmount')->willReturn(4905);
        $payment->method('getCurrencyCode')->willReturn('EUR');
        $payment->method('getId')->willReturn(42);

        self::assertSame('49.05EUR', CmcicForm::amount($payment));
        self::assertSame('P00000000042', CmcicForm::reference($payment));
    }

    private function config(): CmcicConfig
    {
        return new CmcicConfig('1234567', 'societe', self::KEY, 'test');
    }
}
