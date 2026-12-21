<?php

declare(strict_types=1);

namespace Webso\Arca\Auth;

use Webso\Arca\Configuration\ArcaConfig;
use Webso\Arca\Contracts\TicketStorageInterface;
use Webso\Arca\Exceptions\AuthenticationException;
use Webso\Arca\Exceptions\ConnectionException;
use Webso\Arca\Exceptions\ValidationException;
use Webso\Arca\Contracts\WsaaClientInterface;

final readonly class TicketManager
{
    private WsaaClientInterface $wsaa;

    private TicketStorageInterface $storage;

    private CertificateManager $certificateManager;

    public function __construct(
        private ArcaConfig $config,
        ?TicketStorageInterface $storage = null,
        ?WsaaClientInterface $wsaa = null,
        private int $expirationMargin = 0,
    ) {
        if ($this->expirationMargin < 0) {
            throw new ValidationException(
                'El margen de vencimiento no puede ser negativo.',
                ValidationException::INVALID_CONFIGURATION,
            );
        }

        $this->storage = $storage ?? new FileTicketStorage(
            $this->config->ticketsDirectory(),
        );

        $this->wsaa = $wsaa ?? new WsaaClient(
            $this->config,
        );

        $this->certificateManager = new CertificateManager(
            $this->config,
        );
    }

    // ==========================================
    // OBTENER TICKET DE ACCESO
    // ==========================================

    public function getTicket(string $service): AccessTicket
    {
        $service = $this->normalizeService($service);

        $key = $this->buildKey($service);

        // ==========================================
        // RECUPERAR TICKET SIN BLOQUEAR
        // ==========================================

        $ticket = $this->storage->get($key);

        if ($this->isUsable($ticket)) {
            return $ticket;
        }

        // ==========================================
        // OBTENER BLOQUEO EXCLUSIVO
        // ==========================================

        return $this->storage->synchronized(
            $key,
            function () use ($key, $service): AccessTicket {

                // Otro proceso podría haber renovado el
                // ticket mientras esperábamos el bloqueo.

                $cachedTicket = $this->storage->get($key);

                if ($this->isUsable($cachedTicket)) {
                    return $cachedTicket;
                }

                // ==========================================
                // SOLICITAR O RENOVAR TICKET
                // ==========================================

                try {
                    $newTicket = $this->wsaa->login($service);

                    $this->validateNewTicket($newTicket);
                } catch (
                    AuthenticationException
                    | ConnectionException $exception
                ) {
                    // ==========================================
                    // CONSERVAR TICKET ANTERIOR
                    // ==========================================

                    if (
                        $this->canUseFallback($exception)
                        && $this->isCurrentlyValid($cachedTicket)
                    ) {
                        return $cachedTicket;
                    }

                    throw $exception;
                }

                // ==========================================
                // ALMACENAR NUEVO TICKET
                // ==========================================

                $this->storage->put(
                    $key,
                    $newTicket,
                );

                return $newTicket;
            },
        );
    }

    // ==========================================
    // OBTENER TICKET ALMACENADO
    // ==========================================

    public function getCachedTicket(
        string $service,
    ): ?AccessTicket {

        $service = $this->normalizeService($service);

        return $this->storage->get(
            $this->buildKey($service),
        );
    }

    // ==========================================
    // COMPROBAR TICKET VIGENTE
    // ==========================================

    public function hasValidTicket(string $service): bool
    {
        return $this->isCurrentlyValid(
            $this->getCachedTicket($service),
        );
    }

    // ==========================================
    // COMPROBAR SI NECESITA RENOVACIÓN
    // ==========================================

    public function needsRenewal(string $service): bool
    {
        return !$this->isUsable(
            $this->getCachedTicket($service),
        );
    }

    // ==========================================
    // VALIDAR VIGENCIA CON MARGEN
    // ==========================================

    private function isUsable(?AccessTicket $ticket): bool
    {
        return $ticket !== null
            && $ticket->isValid(
                $this->expirationMargin,
            );
    }

    // ==========================================
    // VALIDAR VIGENCIA REAL
    // ==========================================

    private function isCurrentlyValid(
        ?AccessTicket $ticket,
    ): bool {

        return $ticket !== null
            && $ticket->isValid(0);
    }

    // ==========================================
    // VALIDAR NUEVO TICKET
    // ==========================================

    private function validateNewTicket(
        AccessTicket $ticket,
    ): void {

        if ($ticket->isExpired()) {
            throw new AuthenticationException(
                'WSAA devolvió un ticket de acceso vencido.',
                AuthenticationException::EXPIRED_ACCESS_TICKET,
            );
        }

        if (!$ticket->isValid(0)) {
            throw new AuthenticationException(
                'WSAA devolvió un ticket que todavía no está vigente.',
                AuthenticationException::INVALID_ACCESS_TICKET,
            );
        }
    }

    // ==========================================
    // COMPROBAR SI SE PERMITE USAR EL TICKET
    // ANTERIOR ANTE UN ERROR DE RENOVACIÓN
    // ==========================================

    private function canUseFallback(
        AuthenticationException|ConnectionException $exception,
    ): bool {

        if ($exception instanceof ConnectionException) {
            return true;
        }

        return $exception->getCode()
            === AuthenticationException::ALREADY_AUTHENTICATED;
    }

    // ==========================================
    // NORMALIZAR Y VALIDAR SERVICIO
    // ==========================================

    private function normalizeService(string $service): string
    {
        $service = trim($service);

        if ($service === '') {
            throw new AuthenticationException(
                'Debe indicar el servicio de ARCA.',
                AuthenticationException::INVALID_SERVICE,
            );
        }

        if (!preg_match(
            '/\A[A-Za-z][A-Za-z0-9_-]{2,31}\z/',
            $service,
        )) {
            throw new AuthenticationException(
                'El identificador del servicio web '
                    . 'no tiene un formato válido.',
                AuthenticationException::INVALID_SERVICE,
            );
        }

        return $service;
    }

    // ==========================================
    // GENERAR CLAVE DE ALMACENAMIENTO
    // ==========================================

    private function buildKey(string $service): string
    {
        $fingerprint = $this->certificateManager
            ->fingerprint();

        return hash(
            'sha256',
            implode('|', [
                $this->config->environment(),
                $service,
                $fingerprint,
            ]),
        );
    }
}
