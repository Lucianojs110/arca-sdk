<?php

declare(strict_types=1);

namespace Webso\Arca\Exceptions;

/**
 * Representa un error relacionado con los certificados
 * digitales o las claves privadas.
 */
final class CertificateException extends ArcaException
{
    public const CERTIFICATE_NOT_FOUND = 1001;

    public const PRIVATE_KEY_NOT_FOUND = 1002;

    public const INVALID_CERTIFICATE = 1003;

    public const INVALID_PRIVATE_KEY = 1004;

    public const CERTIFICATE_EXPIRED = 1005;

    public const CERTIFICATE_NOT_YET_VALID = 1006;

    public const KEY_MISMATCH = 1007;

    public const CERTIFICATE_READ_ERROR = 1008;

    public const PRIVATE_KEY_READ_ERROR = 1009;
}
