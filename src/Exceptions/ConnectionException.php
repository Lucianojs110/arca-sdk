<?php

declare(strict_types=1);

namespace Webso\Arca\Exceptions;

final class ConnectionException extends ArcaException
{
    public const WSDL_LOAD_FAILED = 3001;

    public const SOAP_CLIENT_FAILED = 3002;

    public const REQUEST_FAILED = 3003;

    public const CONNECTION_TIMEOUT = 3004;

    public const SERVICE_UNAVAILABLE = 3005;

    public const UNCERTAIN_RESULT = 3006;

    public function isUncertain(): bool
    {
        return $this->getCode() === self::UNCERTAIN_RESULT;
    }
}
