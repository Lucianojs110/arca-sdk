<?php

declare(strict_types=1);

namespace Webso\Arca\Exceptions;

use Throwable;

final class WebServiceException extends ArcaException
{
    public function __construct(
        string $message,
        private readonly string $service,
        private readonly string $operation,
        private readonly array $errors = [],
        private readonly array $events = [],
        int $code = 0,
        ?Throwable $previous = null,
    ) {
        parent::__construct(
            $message,
            $code,
            $previous,
        );
    }

    public function getService(): string
    {
        return $this->service;
    }

    public function getOperation(): string
    {
        return $this->operation;
    }

    public function getErrors(): array
    {
        return $this->errors;
    }

    public function getEvents(): array
    {
        return $this->events;
    }

    public function hasErrorCode(int $code): bool
    {
        foreach ($this->errors as $error) {
            $errorCode = is_array($error)
                ? ($error['Code'] ?? null)
                : ($error->Code ?? null);

            if (
                $errorCode !== null
                && (string) $errorCode === (string) $code
            ) {
                return true;
            }
        }

        return false;
    }
}
