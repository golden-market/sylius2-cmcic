<?php

declare(strict_types=1);

namespace Tests\GoldenMarket\SyliusCmcicPlugin\Unit;

use Doctrine\ORM\EntityManagerInterface;
use GoldenMarket\SyliusCmcicPlugin\Cmcic\CmcicConfig;
use GoldenMarket\SyliusCmcicPlugin\Cmcic\CmcicForm;
use GoldenMarket\SyliusCmcicPlugin\Cmcic\CmcicNotification;
use GoldenMarket\SyliusCmcicPlugin\Cmcic\CmcicSeal;
use GoldenMarket\SyliusCmcicPlugin\Controller\NotifyController;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\EventDispatcher\EventDispatcherInterface;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Sylius\Abstraction\StateMachine\StateMachineInterface;
use Sylius\Component\Core\Model\PaymentInterface;
use Sylius\Component\Payment\Model\GatewayConfigInterface;
use Sylius\Component\Payment\Model\PaymentMethodInterface;
use Sylius\Component\Payment\Model\PaymentRequestInterface;
use Sylius\Component\Payment\Repository\PaymentRequestRepositoryInterface;
use Symfony\Component\HttpFoundation\Request;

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
        $request->method('getMethod')->willReturn($this->method($config));
        $requests = $this->createStub(PaymentRequestRepositoryInterface::class);
        $requests->method('find')->willReturn($request);
        $entityManager = $this->createStub(EntityManagerInterface::class);
        $entityManager->method('wrapInTransaction')->willReturnCallback(static fn (callable $work): mixed => $work());
        $stateMachine = $this->createMock(StateMachineInterface::class);
        $stateMachine->method('can')->willReturn(true);
        $stateMachine->expects(self::exactly($completions))->method('apply');

        $events = $this->createMock(EventDispatcherInterface::class);
        $events->expects(self::exactly($completions))->method('dispatch');

        $seal = new CmcicSeal();
        $data = [
            'TPE' => '1234567',
            'montant' => $amount,
            'reference' => CmcicForm::reference($payment),
            'texte-libre' => base64_encode('{"hash":"01a2b694-f88c-73a4-b56d-49885a93981b"}'),
            'code-retour' => $code,
        ];
        $data['MAC'] = $seal->seal($data, $config);

        self::assertTrue((new CmcicNotification($seal, $entityManager, $requests, $stateMachine, new NullLogger(), $events))->receive($data));
    }

    /** @return iterable<string, array{array<string, string>, bool, bool}> data changed, signed again, expected answer */
    public static function ignored(): iterable
    {
        yield 'bad signature' => [['MAC' => 'bad'], false, false];
        yield 'another terminal' => [['TPE' => '7654321'], true, false];
        yield 'another reference' => [['reference' => 'P00000000001'], true, true];
        yield 'no payment named' => [['texte-libre' => ''], true, false];
    }

    /** @param array<string, string> $change */
    #[DataProvider('ignored')]
    public function testNothingIsCompletedOtherwise(array $change, bool $sign, bool $answer): void
    {
        $this->receive('new', $change, $sign, $answer);
    }

    public function testACompletedPaymentIsNotCompletedTwice(): void
    {
        $this->receive('completed', [], true, true);
    }

    /** @param array<string, string> $change */
    private function receive(string $state, array $change, bool $sign, bool $answer): void
    {
        $config = new CmcicConfig('1234567', 'societe', self::KEY, 'test');
        $payment = $this->createStub(PaymentInterface::class);
        $payment->method('getId')->willReturn(42);
        $payment->method('getAmount')->willReturn(4905);
        $payment->method('getCurrencyCode')->willReturn('EUR');
        $payment->method('getState')->willReturn($state);
        $request = $this->createStub(PaymentRequestInterface::class);
        $request->method('getPayment')->willReturn($payment);
        $request->method('getMethod')->willReturn($this->method($config));
        $requests = $this->createStub(PaymentRequestRepositoryInterface::class);
        $requests->method('find')->willReturn($request);
        $entityManager = $this->createStub(EntityManagerInterface::class);
        $entityManager->method('wrapInTransaction')->willReturnCallback(static fn (callable $work): mixed => $work());
        $stateMachine = $this->createMock(StateMachineInterface::class);
        $stateMachine->method('can')->willReturn(true);
        $stateMachine->expects(self::never())->method('apply');

        $seal = new CmcicSeal();
        $data = $change + [
            'TPE' => '1234567',
            'montant' => '49.05EUR',
            'reference' => CmcicForm::reference($payment),
            'texte-libre' => base64_encode('{"hash":"01a2b694-f88c-73a4-b56d-49885a93981b"}'),
            'code-retour' => 'payetest',
        ];
        if ($sign) {
            $data['MAC'] = $seal->seal($data, $config);
        }
        $notification = new CmcicNotification($seal, $entityManager, $requests, $stateMachine, new NullLogger(), $this->createStub(EventDispatcherInterface::class));

        self::assertSame($answer, $notification->receive($data));
    }

    /** The card was chosen, then cheque while Monetico's page was open: the card is what paid. */
    public function testTheCardIsRecordedWhenTheMethodHadChanged(): void
    {
        $card = $this->method(new CmcicConfig('1234567', 'societe', self::KEY, 'test'));
        $payment = $this->createMock(PaymentInterface::class);
        $payment->method('getId')->willReturn(42);
        $payment->method('getAmount')->willReturn(4905);
        $payment->method('getCurrencyCode')->willReturn('EUR');
        $payment->method('getState')->willReturn('new');
        $payment->method('getMethod')->willReturn($this->createStub(PaymentMethodInterface::class));
        $payment->expects(self::once())->method('setMethod')->with($card);

        $this->notify($payment, $card, new NullLogger(), 'A1');
    }

    public function testASecondAuthorisationIsReported(): void
    {
        $payment = $this->createStub(PaymentInterface::class);
        $payment->method('getId')->willReturn(42);
        $payment->method('getState')->willReturn('completed');
        $payment->method('getDetails')->willReturn(['cmcic' => ['numauto' => 'A1']]);
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::once())->method('critical');

        $this->notify($payment, null, $logger, 'B2');
    }

    private function notify(PaymentInterface $payment, ?PaymentMethodInterface $requested, LoggerInterface $logger, string $numauto): void
    {
        $config = new CmcicConfig('1234567', 'societe', self::KEY, 'test');
        $request = $this->createStub(PaymentRequestInterface::class);
        $request->method('getPayment')->willReturn($payment);
        $request->method('getMethod')->willReturn($requested ?? $this->method($config));
        $requests = $this->createStub(PaymentRequestRepositoryInterface::class);
        $requests->method('find')->willReturn($request);
        $entityManager = $this->createStub(EntityManagerInterface::class);
        $entityManager->method('wrapInTransaction')->willReturnCallback(static fn (callable $work): mixed => $work());
        $stateMachine = $this->createStub(StateMachineInterface::class);
        $stateMachine->method('can')->willReturn(true);

        $seal = new CmcicSeal();
        $data = [
            'TPE' => '1234567',
            'montant' => '49.05EUR',
            'reference' => CmcicForm::reference($payment),
            'texte-libre' => base64_encode('{"hash":"01a2b694-f88c-73a4-b56d-49885a93981b"}'),
            'code-retour' => 'payetest',
            'numauto' => $numauto,
        ];
        $data['MAC'] = $seal->seal($data, $config);

        (new CmcicNotification($seal, $entityManager, $requests, $stateMachine, $logger, $this->createStub(EventDispatcherInterface::class)))->receive($data);
    }

    private function method(CmcicConfig $config): PaymentMethodInterface
    {
        $gateway = $this->createStub(GatewayConfigInterface::class);
        $gateway->method('getFactoryName')->willReturn('cmcic');
        $gateway->method('getConfig')->willReturn(['tpe' => $config->tpe, 'company' => $config->company, 'key' => $config->key, 'mode' => $config->isProduction() ? 'production' : 'test']);
        $method = $this->createStub(PaymentMethodInterface::class);
        $method->method('getGatewayConfig')->willReturn($gateway);

        return $method;
    }

    public function testAMethodWithoutContractAcceptsNothing(): void
    {
        $config = new CmcicConfig('1234567', 'societe', self::KEY, 'test');
        $request = $this->createStub(PaymentRequestInterface::class);
        $request->method('getPayment')->willReturn($this->createStub(PaymentInterface::class));
        $request->method('getMethod')->willReturn($this->method(new CmcicConfig()));
        $requests = $this->createStub(PaymentRequestRepositoryInterface::class);
        $requests->method('find')->willReturn($request);
        $data = ['TPE' => '', 'texte-libre' => base64_encode('{"hash":"01a2b694-f88c-73a4-b56d-49885a93981b"}'), 'code-retour' => 'payetest'];
        $data['MAC'] = (new CmcicSeal())->seal($data, $config);
        $notification = new CmcicNotification(new CmcicSeal(), $this->createStub(EntityManagerInterface::class), $requests, $this->createStub(StateMachineInterface::class), new NullLogger(), $this->createStub(EventDispatcherInterface::class));

        self::assertFalse($notification->receive($data));
        // What the bank reads back when a notification is refused.
        $response = (new NotifyController($notification))(new Request(request: $data));
        self::assertSame("version=2\ncdr=1\n", $response->getContent());
    }
}
