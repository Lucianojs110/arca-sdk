<?php

declare(strict_types=1);

namespace Webso\Arca\Contracts;

use Webso\Arca\Auth\AccessTicket;

interface WsaaClientInterface
{
    /**
     * Solicitar un ticket de acceso para un servicio web.
     */
    public function login(string $service): AccessTicket;
}
