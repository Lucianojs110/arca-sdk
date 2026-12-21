<?php

declare(strict_types=1);

namespace Webso\Arca\Auth;

use DateInterval;
use DateTimeImmutable;
use SensitiveParameter;
use Webso\Arca\Exceptions\AuthenticationException;
use Webso\Arca\Exceptions\ValidationException;

final readonly class AccessTicket
{
    private const CLOCK_SKEW_SECONDS = 60;

    public function __construct(
        #[SensitiveParameter]
        private string $token,

        #[SensitiveParameter]
        private string $sign,

        public DateTimeImmutable $generationTime,

        public DateTimeImmutable $expirationTime,
    ) {
        if (trim($this->token) === '') {
            throw new AuthenticationException(
                'El token de acceso no puede estar vacío.',
                AuthenticationException::INVALID_ACCESS_TICKET,
            );
        }

        if (trim($this->sign) === '') {
            throw new AuthenticationException(
                'La firma de acceso no puede estar vacía.',
                AuthenticationException::INVALID_ACCESS_TICKET,
            );
        }

        if ($this->expirationTime <= $this->generationTime) {
            throw new AuthenticationException(
                'La fecha de vencimiento debe ser posterior '
                    . 'a la fecha de generación.',
                AuthenticationException::INVALID_ACCESS_TICKET,
            );
        }
    }

    // ==========================================
    // TOKEN DE ACCESO
    // ==========================================

    public function token(): string
    {
        return $this->token;
    }

    // ==========================================
    // FIRMA DE ACCESO
    // ==========================================

    public function sign(): string
    {
        return $this->sign;
    }

    // ==========================================
    // VERIFICAR VENCIMIENTO
    // ==========================================

    public function isExpired(
        ?DateTimeImmutable $now = null
    ): bool {

        $now ??= new DateTimeImmutable();

        return $now >= $this->expirationTime;
    }

    // ==========================================
    // VERIFICAR VIGENCIA
    // ==========================================

    public function isValid(
        int $marginSeconds = 60,
        ?DateTimeImmutable $now = null
    ): bool {

        if ($marginSeconds < 0) {
            throw new ValidationException(
                'El margen de seguridad no puede ser negativo.',
                ValidationException::INVALID_FIELD,
            );
        }

        $now ??= new DateTimeImmutable();

        if ($this->isExpired($now)) {
            return false;
        }

        // Tolerancia para pequeños desfases entre
        // el reloj local y el servidor de WSAA.
        $allowedGenerationTime = $now->add(
            new DateInterval('PT' . self::CLOCK_SKEW_SECONDS . 'S')
        );

        if ($allowedGenerationTime < $this->generationTime) {
            return false;
        }

        return $this->remainingSeconds($now) > $marginSeconds;
    }

    // ==========================================
    // SEGUNDOS RESTANTES
    // ==========================================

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

    // ==========================================
    // INFORMACIÓN DE DEPURACIÓN
    // ==========================================

    public function __debugInfo(): array
    {
        return [
            'token' => '[REDACTED]',

            'sign' => '[REDACTED]',

            'generationTime' =>
            $this->generationTime->format(DATE_ATOM),

            'expirationTime' =>
            $this->expirationTime->format(DATE_ATOM),

            'expired' => $this->isExpired(),

            'remainingSeconds' => $this->remainingSeconds(),
        ];
    }
}
