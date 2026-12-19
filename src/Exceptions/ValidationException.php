<?php

declare(strict_types=1);

namespace Webso\Arca\Exceptions;

final class ValidationException extends ArcaException
{
    public const REQUIRED_FIELD = 4001;

    public const INVALID_FIELD = 4002;

    public const INVALID_AMOUNT = 4003;

    public const INVALID_DATE = 4004;

    public const INVALID_DOCUMENT = 4005;

    public const INVALID_VOUCHER_TYPE = 4006;

    public const INVALID_POINT_OF_SALE = 4007;

    public const INVALID_VOUCHER_NUMBER = 4008;

    public const INVALID_CURRENCY = 4009;

    public const INVALID_EXCHANGE_RATE = 4010;

    public const INVALID_ASSOCIATED_VOUCHER = 4011;

    public const INVALID_VAT = 4012;

    public const INVALID_TAX = 4013;

    public const INVALID_QR_DATA = 4014;

    public const INVALID_CONFIGURATION = 4015;
}
