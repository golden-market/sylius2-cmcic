<?php

declare(strict_types=1);

namespace Tests\GoldenMarket\SyliusCmcicPlugin\Unit;

use Doctrine\ORM\EntityManagerInterface;
use GoldenMarket\SyliusCmcicPlugin\Cmcic\CmcicConfig;
use GoldenMarket\SyliusCmcicPlugin\Cmcic\CmcicForm;
use GoldenMarket\SyliusCmcicPlugin\Cmcic\CmcicNotification;
use GoldenMarket\SyliusCmcicPlugin\Cmcic\CmcicSeal;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Sylius\Abstraction\StateMachine\StateMachineInterface;
use Sylius\Component\Core\Model\PaymentInterface;
use Sylius\Component\Payment\Model\PaymentRequestInterface;
use Sylius\Component\Payment\Repository\PaymentRequestRepositoryInterface;

final class CmcicNotificationTest extends TestCase
{
    /** Not a real key. */
    private const KEY = '0123456789ABCDEF0123456789ABCDEF01234567';

    /** @return iterable<string, array{string, string, string, int}> */
    public static function notifications(): iterable
    {
        yield 'paid on the test platform' => ['test', 'payetest', '49.05EUR', 1];
        yield 'paid for real' => ['production', 'paiement', '49.05EUR', 1];
        yield 'a test payment pays nothing in production' => ['production', 'payetest', '49.05EUR', 0];
        yield 'another amount' => ['test', 'payetest', '1.00EUR', 0];
        yield 'refused' => ['test', 'Annulation', '49.05EUR', 0];
    }

    #[DataProvider('notifications')]
    public function testOnlyTheExpectedPaymentIsCompleted(string $mode, string $code, string $amount, int $completions): void
    {
        $config = new CmcicConfig('1234567', 'societe', self::KEY, $mode);
        $payment = $this->createStub(PaymentInterface::class);
        $payment->method('getId')->willReturn(42);
        $payment->method('getAmount')->willReturn(4905);
        $payment->method('getCurrencyCode')->willReturn('EUR');
        $payment->method('getState')->willReturn('new');

        $request = $this->createStub(PaymentRequestInterface::class);
        $request->method('getPayment')->willReturn($payment);
        $requests = $this->createStub(PaymentRequestRepositoryInterface::class);
        $requests->method('find')->willReturn($request);
        $entityManager = $this->createStub(EntityManagerInterface::class);
        $entityManager->method('wrapInTransaction')->willReturnCallback(static fn (callable $work): mixed => $work());
        $stateMachine = $this->createMock(StateMachineInterface::class);
        $stateMachine->method('can')->willReturn(true);
        $stateMachine->expects(self::exactly($completions))->method('apply');

        $seal = new CmcicSeal($config);
        $data = [
            'TPE' => '1234567',
            'montant' => $amount,
            'reference' => CmcicForm::reference($payment),
            'texte-libre' => base64_encode('{"hash":"01a2b694-f88c-73a4-b56d-49885a93981b"}'),
            'code-retour' => $code,
        ];
        $data['MAC'] = $seal->seal($data);

        self::assertTrue((new CmcicNotification($config, $seal, $entityManager, $requests, $stateMachine, new NullLogger()))->receive($data));
    }
}
