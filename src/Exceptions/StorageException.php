<?php

declare(strict_types=1);

namespace Webso\Arca\Exceptions;

final class StorageException extends ArcaException
{
    public const DIRECTORY_CREATION_FAILED = 6001;

    public const INVALID_PERMISSIONS = 6002;

    public const READ_FAILED = 6003;

    public const WRITE_FAILED = 6004;

    public const DELETE_FAILED = 6005;

    public const TEMPORARY_FILE_FAILED = 6006;

    public const LOCK_FAILED = 6007;

    public const SERIALIZATION_FAILED = 6008;

    public const INVALID_CALLBACK_RESULT = 6009;
}
