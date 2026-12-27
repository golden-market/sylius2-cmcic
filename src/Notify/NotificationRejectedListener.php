<?php

declare(strict_types=1);

namespace GoldenMarket\SyliusCmcicPlugin\Notify;

use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;

/** What the bank reads back when a notification is refused. */
#[AsEventListener(event: 'kernel.exception')]
final class NotificationRejectedListener
{
    public function __invoke(ExceptionEvent $event): void
    {
        if (!$event->getThrowable() instanceof NotificationRejected) {
            return;
        }

        $event->allowCustomResponseCode();
        $event->setResponse(new Response("version=2\ncdr=1\n", Response::HTTP_OK, ['Content-Type' => 'text/plain']));
    }
}
