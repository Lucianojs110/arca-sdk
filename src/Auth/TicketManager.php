<?php

declare(strict_types=1);

namespace Webso\Arca\Auth;

use Webso\Arca\Configuration\ArcaConfig;
use Webso\Arca\Contracts\TicketStorageInterface;
use Webso\Arca\Exceptions\AuthenticationException;
use Webso\Arca\Exceptions\ValidationException;

final readonly class TicketManager
{
    private WsaaClient $wsaa;

    private TicketStorageInterface $storage;

    private CertificateManager $certificateManager;

    public function __construct(
        private ArcaConfig $config,
        ?TicketStorageInterface $storage = null,
        ?WsaaClient $wsaa = null,
        private int $expirationMargin = 60,
    ) {
        if ($this->expirationMargin < 0) {
            throw new ValidationException(
                'El margen de vencimiento no puede ser negativo.',
                ValidationException::INVALID_CONFIGURATION,
            );
        }

        $this->storage = $storage ?? new FileTicketStorage(
            $this->config->ticketsDirectory()
        );

        $this->wsaa = $wsaa ?? new WsaaClient(
            $this->config
        );

        $this->certificateManager = new CertificateManager(
            $this->config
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

                // Comprobar nuevamente el almacenamiento.
                //
                // Otro proceso podría haber generado un ticket
                // mientras esperábamos obtener el bloqueo.

                $ticket = $this->storage->get($key);

                if ($this->isUsable($ticket)) {
                    return $ticket;
                }

                // ==========================================
                // SOLICITAR NUEVO TICKET A WSAA
                // ==========================================

                $ticket = $this->wsaa->login($service);

                // ==========================================
                // VALIDAR VENCIMIENTO
                // ==========================================

                if ($ticket->isExpired()) {
                    throw new AuthenticationException(
                        'WSAA devolvió un ticket de acceso vencido.',
                        AuthenticationException::EXPIRED_ACCESS_TICKET,
                    );
                }

                // ==========================================
                // ALMACENAR TICKET OBTENIDO
                // ==========================================

                $this->storage->put($key, $ticket);

                return $ticket;
            }
        );
    }

    // ==========================================
    // OBTENER TICKET ALMACENADO
    // ==========================================

    public function getCachedTicket(
        string $service
    ): ?AccessTicket {

        $service = $this->normalizeService($service);

        return $this->storage->get(
            $this->buildKey($service)
        );
    }

    // ==========================================
    // COMPROBAR TICKET VIGENTE
    // ==========================================

    public function hasValidTicket(string $service): bool
    {
        return $this->isUsable(
            $this->getCachedTicket($service)
        );
    }

    // ==========================================
    // VALIDAR VIGENCIA
    // ==========================================

    private function isUsable(?AccessTicket $ticket): bool
    {
        return $ticket !== null
            && $ticket->isValid($this->expirationMargin);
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
            $service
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
            ])
        );
    }
}
