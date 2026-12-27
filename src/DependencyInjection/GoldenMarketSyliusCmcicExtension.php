<?php

declare(strict_types=1);

namespace GoldenMarket\SyliusCmcicPlugin\DependencyInjection;

use Symfony\Component\Config\FileLocator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Extension\Extension;
use Symfony\Component\DependencyInjection\Extension\PrependExtensionInterface;
use Symfony\Component\DependencyInjection\Loader\PhpFileLoader;

final class GoldenMarketSyliusCmcicExtension extends Extension implements PrependExtensionInterface
{
    public function prepend(ContainerBuilder $container): void
    {
        $fields = ['cmcic' => ['template' => '@GoldenMarketSyliusCmcicPlugin/admin/gateway_configuration.html.twig']];
        $container->prependExtensionConfig('sylius_twig_hooks', ['hooks' => [
            'sylius_admin.payment_method.create.content.form.sections.gateway_configuration.cmcic' => $fields,
            'sylius_admin.payment_method.update.content.form.sections.gateway_configuration.cmcic' => $fields,
        ]]);
    }

    public function load(array $configs, ContainerBuilder $container): void
    {
        (new PhpFileLoader($container, new FileLocator(__DIR__ . '/../../config')))->load('services.php');
    }
}
