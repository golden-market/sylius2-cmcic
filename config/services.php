<?php

declare(strict_types=1);

use GoldenMarket\SyliusCmcicPlugin\Cmcic\CmcicConfig;
use GoldenMarket\SyliusCmcicPlugin\Command\CreateCardMethodCommand;
use GoldenMarket\SyliusCmcicPlugin\CommandProvider\CapturePaymentRequestCommandProvider;
use GoldenMarket\SyliusCmcicPlugin\CommandProvider\NotifyPaymentRequestCommandProvider;
use GoldenMarket\SyliusCmcicPlugin\CommandProvider\StatusPaymentRequestCommandProvider;
use GoldenMarket\SyliusCmcicPlugin\Provider\CaptureHttpResponseProvider;
use Sylius\Bundle\PaymentBundle\CommandProvider\ActionsCommandProvider;
use Sylius\Bundle\PaymentBundle\Provider\ActionsHttpResponseProvider;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use function Symfony\Component\DependencyInjection\Loader\Configurator\tagged_locator;

return static function (ContainerConfigurator $container): void {
    $services = $container->services()->defaults()->autowire()->autoconfigure();

    $services->load('GoldenMarket\SyliusCmcicPlugin\Cmcic\\', '../src/Cmcic/')
        ->exclude('../src/Cmcic/{CmcicConfig,CardPaymentCompleted}.php');
    $services->set(CreateCardMethodCommand::class);
    $services->load('GoldenMarket\SyliusCmcicPlugin\CommandHandler\\', '../src/CommandHandler/');
    $services->load('GoldenMarket\SyliusCmcicPlugin\Notify\\', '../src/Notify/')
        ->exclude('../src/Notify/NotificationRejected.php');
    $services->load('GoldenMarket\SyliusCmcicPlugin\Provider\\', '../src/Provider/');

    // One command per action, as the Sylius gateways do.
    $commands = 'golden_market_cmcic.command_provider';
    $services->set($commands, ActionsCommandProvider::class)
        ->args([tagged_locator($commands, indexAttribute: 'action')])
        ->tag('sylius.payment_request.command_provider', ['gateway_factory' => CmcicConfig::GATEWAY]);
    foreach ([
        'capture' => CapturePaymentRequestCommandProvider::class,
        'status' => StatusPaymentRequestCommandProvider::class,
        'notify' => NotifyPaymentRequestCommandProvider::class,
    ] as $action => $class) {
        $services->set($class)->tag($commands, ['action' => $action]);
    }

    // Only the capture answers with a page; after the others Sylius goes on.
    $responses = 'golden_market_cmcic.http_response';
    $services->set($responses, ActionsHttpResponseProvider::class)
        ->args([tagged_locator($responses, indexAttribute: 'action')])
        ->tag('sylius.payment_request.provider.http_response', ['gateway_factory' => CmcicConfig::GATEWAY]);
    $services->get(CaptureHttpResponseProvider::class)->tag($responses, ['action' => 'capture']);
};
