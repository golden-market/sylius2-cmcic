<?php

declare(strict_types=1);

namespace Tests\GoldenMarket\SyliusCmcicPlugin\Unit;

use GoldenMarket\SyliusCmcicPlugin\Cmcic\CmcicForm;
use GoldenMarket\SyliusCmcicPlugin\Cmcic\CmcicSeal;
use GoldenMarket\SyliusCmcicPlugin\Command\CapturePaymentRequest;
use GoldenMarket\SyliusCmcicPlugin\CommandHandler\CapturePaymentRequestHandler;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Sylius\Abstraction\StateMachine\StateMachineInterface;
use Sylius\Bundle\PaymentBundle\Provider\PaymentRequestProviderInterface;
use Sylius\Component\Core\Model\OrderInterface;
use Sylius\Component\Core\Model\PaymentInterface;
use Sylius\Component\Payment\Model\PaymentRequestInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

final class CapturePaymentRequestTest extends TestCase
{
    use CardFixtures;

    /** @return iterable<string, array{string, bool, array<string, string>|null}> payment state, same method, contract */
    public static function refused(): iterable
    {
        yield 'cancelled payment' => ['cancelled', true, null];
        yield 'completed payment' => ['completed', true, null];
        yield 'another method chosen since' => ['new', false, null];
        yield 'no contract' => ['new', true, []];
    }

    /** @param array<string, string>|null $contract */
    #[DataProvider('refused')]
    public function testNoFormIsPreparedForAnOldAddress(string $state, bool $sameMethod, ?array $contract): void
    {
        $method = $this->method($contract);
        $payment = $this->createStub(PaymentInterface::class);
        $payment->method('getState')->willReturn($state);
        $payment->method('getOrder')->willReturn($this->createStub(OrderInterface::class));
        $payment->method('getMethod')->willReturn($sameMethod ? $method : $this->method());
        $request = $this->createMock(PaymentRequestInterface::class);
        $request->method('getPayment')->willReturn($payment);
        $request->method('getMethod')->willReturn($method);
        $request->expects(self::once())->method('setResponseData')->with([]);
        $provider = $this->createStub(PaymentRequestProviderInterface::class);
        $provider->method('provide')->willReturn($request);

        (new CapturePaymentRequestHandler($provider, new CmcicForm(new CmcicSeal()), $this->createStub(UrlGeneratorInterface::class), $this->createStub(StateMachineInterface::class)))(new CapturePaymentRequest('hash'));
    }
}
