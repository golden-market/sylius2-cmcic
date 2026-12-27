<?php

declare(strict_types=1);

namespace GoldenMarket\SyliusCmcicPlugin\Cmcic;

use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;
use Symfony\Component\Form\AbstractType;

/** Nothing to type in the admin: the keys are environment variables. */
#[AutoconfigureTag('sylius.gateway_configuration_type', ['type' => CmcicConfig::GATEWAY, 'label' => 'golden_market_cmcic.gateway'])]
final class CmcicGatewayType extends AbstractType
{
}
