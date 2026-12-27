<?php

declare(strict_types=1);

namespace GoldenMarket\SyliusCmcicPlugin\Controller;

use GoldenMarket\SyliusCmcicPlugin\Cmcic\CmcicNotification;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/** The "CGI2" address to give to CM-CIC. Called by their server, never by the customer. */
final class NotifyController
{
    public function __construct(private readonly CmcicNotification $notification)
    {
    }

    public function __invoke(Request $request): Response
    {
        $data = array_filter($request->request->all(), is_string(...));

        return new Response(
            sprintf("version=2\ncdr=%d\n", $this->notification->receive($data) ? 0 : 1),
            Response::HTTP_OK,
            ['Content-Type' => 'text/plain'],
        );
    }
}
