<?php

declare(strict_types=1);

namespace Tests\GoldenMarket\SyliusCmcicPlugin\Unit;

use GoldenMarket\SyliusCmcicPlugin\Cmcic\CmcicForm;
use GoldenMarket\SyliusCmcicPlugin\Cmcic\CmcicSeal;
use GoldenMarket\SyliusCmcicPlugin\Notify\NotificationData;
use GoldenMarket\SyliusCmcicPlugin\Notify\NotificationRejected;
use GoldenMarket\SyliusCmcicPlugin\Provider\NotifyPaymentProvider;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Sylius\Component\Core\Model\PaymentInterface;
use Sylius\Component\Payment\Model\PaymentRequestInterface;
use Sylius\Component\Payment\Repository\PaymentRequestRepositoryInterface;
use Symfony\Component\HttpFoundation\Request;

final class NotifyPaymentProviderTest extends TestCase
{
    use CardFixtures;

    /** @return iterable<string, array{0: array<string, string>, 1: bool, 2: bool, 3?: array<string, string>}> data changed, signed, accepted, contract of the method */
    public static function notifications(): iterable
    {
        yield 'signed' => [[], true, true];
        yield 'bad seal' => [['MAC' => 'bad'], false, false];
        yield 'another terminal' => [['TPE' => '7654321'], true, false];
        yield 'another reference' => [['reference' => 'P00000000001'], true, false];
        yield 'no payment named' => [['texte-libre' => ''], true, false];
        yield 'method without a contract' => [[], true, false, []];
    }

    /**
     * @param array<string, string> $change
     * @param array<string, string>|null $contract
     */
    #[DataProvider('notifications')]
    public function testOnlyASignedNotificationOfAKnownPaymentIsTaken(array $change, bool $sign, bool $accepted, ?array $contract = null): void
    {
        $payment = $this->createStub(PaymentInterface::class);
        $payment->method('getId')->willReturn(42);
        $capture = $this->createStub(PaymentRequestInterface::class);
        $capture->method('getPayment')->willReturn($payment);
        $requests = $this->createStub(PaymentRequestRepositoryInterface::class);
        $requests->method('find')->willReturn($capture);

        $data = $change + [
            'TPE' => '1234567',
            'reference' => CmcicForm::reference($payment),
            'texte-libre' => base64_encode('{"hash":"01a2b694-f88c-73a4-b56d-49885a93981b"}'),
            'code-retour' => 'payetest',
        ];
        if ($sign) {
            $data['MAC'] = (new CmcicSeal())->seal($data, $this->config());
        }
        $provider = new NotifyPaymentProvider(new CmcicSeal(), new NotificationData($requests), new NullLogger());

        if (!$accepted) {
            $this->expectException(NotificationRejected::class);
        }
        self::assertSame($payment, $provider->getPayment(new Request(request: $data, server: ['REQUEST_METHOD' => 'POST']), $this->method($contract)));
    }
}
