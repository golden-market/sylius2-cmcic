<?php

declare(strict_types=1);

namespace GoldenMarket\SyliusCmcicPlugin\Cmcic;

use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler(bus: 'sylius.payment_request.command_bus')]
final class CmcicRequestHandler
{
    public function __invoke(CmcicRequest $request): void
    {
    }
}
