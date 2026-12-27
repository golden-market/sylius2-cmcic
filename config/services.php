<?php

declare(strict_types=1);

use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

return static function (ContainerConfigurator $container): void {
    // A shop that does not set them still boots: the card is then offered nowhere.
    $parameters = $container->parameters();
    $parameters->set('env(MONETICO_TPE)', '');
    $parameters->set('env(MONETICO_SOCIETE)', '');
    $parameters->set('env(MONETICO_KEY)', '');
    $parameters->set('env(MONETICO_MODE)', 'test');

    $services = $container->services()->defaults()->autowire()->autoconfigure();

    $services->load('GoldenMarket\SyliusCmcicPlugin\Cmcic\\', '../src/Cmcic/');
    $services->load('GoldenMarket\SyliusCmcicPlugin\Command\\', '../src/Command/');
    $services->load('GoldenMarket\SyliusCmcicPlugin\Controller\\', '../src/Controller/')->tag('controller.service_arguments');
};
