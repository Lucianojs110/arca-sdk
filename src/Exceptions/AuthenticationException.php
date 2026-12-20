<?php

declare(strict_types=1);

namespace Webso\Arca\Exceptions;

final class AuthenticationException extends ArcaException
{
    public const INVALID_SERVICE = 2001;

    public const TRA_GENERATION_FAILED = 2002;

    public const CMS_SIGNING_FAILED = 2003;

    public const LOGIN_FAILED = 2004;

    public const INVALID_RESPONSE = 2005;

    public const INVALID_ACCESS_TICKET = 2006;

    public const EXPIRED_ACCESS_TICKET = 2007;

    public const SERVICE_NOT_AUTHORIZED = 2008;

    public const ALREADY_AUTHENTICATED = 2009;
}
