<?php

declare(strict_types=1);

namespace Webso\Arca\Auth;

use DateTimeImmutable;
use InvalidArgumentException;
use SensitiveParameter;

final readonly class AccessTicket
{
    public function __construct(
        #[SensitiveParameter]
        private string $token,

        #[SensitiveParameter]
        private string $sign,

        public DateTimeImmutable $generationTime,

        public DateTimeImmutable $expirationTime,
    ) {
        if (trim($this->token) === '') {
            throw new InvalidArgumentException(
                'El token de acceso no puede estar vacío.'
            );
        }

        if (trim($this->sign) === '') {
            throw new InvalidArgumentException(
                'La firma de acceso no puede estar vacía.'
            );
        }

        if ($this->expirationTime <= $this->generationTime) {
            throw new InvalidArgumentException(
                'La fecha de vencimiento debe ser posterior '
                    . 'a la fecha de generación.'
            );
        }
    }

    public function token(): string
    {
        return $this->token;
    }

    public function sign(): string
    {
        return $this->sign;
    }

    public function isExpired(
        ?DateTimeImmutable $now = null
    ): bool {
        $now ??= new DateTimeImmutable();

        return $now >= $this->expirationTime;
    }

    public function isValid(
        int $marginSeconds = 60,
        ?DateTimeImmutable $now = null
    ): bool {
        if ($marginSeconds < 0) {
            throw new InvalidArgumentException(
                'El margen de seguridad no puede ser negativo.'
            );
        }

        $now ??= new DateTimeImmutable();

        if ($now < $this->generationTime) {
            return false;
        }

        return $this->remainingSeconds($now) > $marginSeconds;
    }

    public function remainingSeconds(
        ?DateTimeImmutable $now = null
    ): int {
        $now ??= new DateTimeImmutable();

        return max(
            0,
            $this->expirationTime->getTimestamp()
                - $now->getTimestamp()
        );
    }

    public function __debugInfo(): array
    {
        return [
            'token' => '[REDACTED]',
            'sign' => '[REDACTED]',
            'generationTime' => $this->generationTime->format(DATE_ATOM),
            'expirationTime' => $this->expirationTime->format(DATE_ATOM),
            'expired' => $this->isExpired(),
            'remainingSeconds' => $this->remainingSeconds(),
        ];
    }
}
