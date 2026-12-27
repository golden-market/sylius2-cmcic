<?php

declare(strict_types=1);

namespace Tests\GoldenMarket\SyliusCmcicPlugin\Unit;

use Doctrine\ORM\EntityManagerInterface;
use GoldenMarket\SyliusCmcicPlugin\Cmcic\CmcicForm;
use GoldenMarket\SyliusCmcicPlugin\Cmcic\CmcicSeal;
use GoldenMarket\SyliusCmcicPlugin\Command\NotifyPaymentRequest;
use GoldenMarket\SyliusCmcicPlugin\CommandHandler\NotifyPaymentRequestHandler;
use GoldenMarket\SyliusCmcicPlugin\Notify\NotificationData;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Sylius\Abstraction\StateMachine\StateMachineInterface;
use Sylius\Bundle\PaymentBundle\Provider\PaymentRequestProviderInterface;
use Sylius\Component\Core\Model\PaymentInterface;
use Sylius\Component\Payment\Model\PaymentRequestInterface;
use Sylius\Component\Payment\Repository\PaymentRequestRepositoryInterface;

final class NotifyPaymentRequestHandlerTest extends TestCase
{
    use CardFixtures;

    /** @return iterable<string, array{string, string, string, string, int, int}> mode, code, amount, payment state, completions, critical logs */
    public static function notifications(): iterable
    {
        yield 'paid on the test platform' => ['test', 'payetest', '49.05EUR', 'new', 1, 0];
        yield 'paid for real' => ['production', 'paiement', '49.05EUR', 'new', 1, 0];
        yield 'a test payment pays nothing in production' => ['production', 'payetest', '49.05EUR', 'new', 0, 0];
        yield 'refused' => ['test', 'Annulation', '49.05EUR', 'new', 0, 0];
        yield 'another amount' => ['test', 'payetest', '1.00EUR', 'new', 0, 1];
        yield 'the same notification again' => ['test', 'payetest', '49.05EUR', 'completed', 0, 0];
        yield 'a second authorisation' => ['test', 'payetest', '49.05EUR', 'completed-before', 0, 1];
    }

    #[DataProvider('notifications')]
    public function testOnlyTheExpectedPaymentIsCompleted(string $mode, string $code, string $amount, string $state, int $completions, int $criticals): void
    {
        $method = $this->method(['tpe' => '1234567', 'company' => 'societe', 'key' => self::KEY, 'mode' => $mode]);
        $payment = $this->createStub(PaymentInterface::class);
        $payment->method('getAmount')->willReturn(4905);
        $payment->method('getCurrencyCode')->willReturn('EUR');
        $payment->method('getState')->willReturn(str_starts_with($state, 'completed') ? 'completed' : $state);
        $payment->method('getMethod')->willReturn($method);
        $payment->method('getDetails')->willReturn(['cmcic' => ['numauto' => 'completed-before' === $state ? 'B2' : 'A1']]);
        $notification = $this->request($payment, $method, ['code-retour' => $code, 'montant' => $amount, 'numauto' => 'A1']);

        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::exactly($criticals))->method('critical');
        $stateMachine = $this->createMock(StateMachineInterface::class);
        $stateMachine->method('can')->willReturnCallback(static fn (object $subject, string $graph): bool => 'sylius_payment' === $graph);
        $stateMachine->expects(self::exactly($completions))->method('apply');

        $this->handle($notification, $stateMachine, $logger);
    }

    public function testAnUnsignedNotificationPaysNothingEvenIfItGotThrough(): void
    {
        $payment = $this->createStub(PaymentInterface::class);
        $payment->method('getAmount')->willReturn(4905);
        $payment->method('getCurrencyCode')->willReturn('EUR');
        $payment->method('getState')->willReturn('new');
        // The payment could be completed: only the seal stands in the way.
        $stateMachine = $this->createMock(StateMachineInterface::class);
        $stateMachine->method('can')->willReturnCallback(static fn (object $subject, string $graph): bool => 'sylius_payment' === $graph);
        $stateMachine->expects(self::never())->method('apply');

        $this->handle($this->request($payment, $this->method(), ['code-retour' => 'payetest', 'montant' => '49.05EUR', 'MAC' => 'bad']), $stateMachine, $this->createStub(LoggerInterface::class));
    }

    /** The card was chosen, then cheque while Monetico's page was open: the card is what paid. */
    public function testTheCardIsRecordedWhenTheMethodHadChanged(): void
    {
        $card = $this->method();
        $payment = $this->createMock(PaymentInterface::class);
        $payment->method('getAmount')->willReturn(4905);
        $payment->method('getCurrencyCode')->willReturn('EUR');
        $payment->method('getState')->willReturn('new');
        $payment->method('getMethod')->willReturn($this->method([], 'offline'));
        $payment->expects(self::once())->method('setMethod')->with($card);
        $stateMachine = $this->createStub(StateMachineInterface::class);
        $stateMachine->method('can')->willReturn(true);

        $this->handle($this->request($payment, $card, ['code-retour' => 'payetest', 'montant' => '49.05EUR']), $stateMachine, $this->createStub(LoggerInterface::class));
    }

    /** @param array<string, string> $data */
    private function request(PaymentInterface $payment, object $method, array $data): PaymentRequestInterface
    {
        $data += ['TPE' => '1234567', 'reference' => CmcicForm::reference($payment)];
        $data['MAC'] ??= (new CmcicSeal())->seal($data, $this->config());
        $request = $this->createStub(PaymentRequestInterface::class);
        $request->method('getPayment')->willReturn($payment);
        $request->method('getMethod')->willReturn($method);
        $request->method('getPayload')->willReturn(['http_request' => ['request' => $data]]);

        return $request;
    }

    private function handle(PaymentRequestInterface $notification, StateMachineInterface $stateMachine, LoggerInterface $logger): void
    {
        $provider = $this->createStub(PaymentRequestProviderInterface::class);
        $provider->method('provide')->willReturn($notification);
        $data = new NotificationData($this->createStub(PaymentRequestRepositoryInterface::class));

        (new NotifyPaymentRequestHandler($provider, $data, new CmcicSeal(), $this->createStub(EntityManagerInterface::class), $stateMachine, $logger))(new NotifyPaymentRequest('01a2b694-f88c-73a4-b56d-49885a93981b'));
    }
}
