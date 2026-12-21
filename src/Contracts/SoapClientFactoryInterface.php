<?php

declare(strict_types=1);

namespace Webso\Arca\Contracts;

use SoapClient;

interface SoapClientFactoryInterface
{
    public function create(
        string $wsdl,
        string $endpoint,
    ): SoapClient;
}
