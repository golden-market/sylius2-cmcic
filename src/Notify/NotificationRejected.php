<?php

declare(strict_types=1);

namespace GoldenMarket\SyliusCmcicPlugin\Notify;

use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

final class NotificationRejected extends BadRequestHttpException
{
}
