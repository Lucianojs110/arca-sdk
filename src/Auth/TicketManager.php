<?php

declare(strict_types=1);

namespace Webso\Arca\Auth;

use InvalidArgumentException;
use Webso\Arca\Configuration\ArcaConfig;
use Webso\Arca\Contracts\TicketStorageInterface;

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
            throw new InvalidArgumentException(
                'El margen de vencimiento no puede ser negativo.'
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

        // Intentar recuperar un ticket vigente sin bloquear.

        $ticket = $this->storage->get($key);

        if ($this->isUsable($ticket)) {
            return $ticket;
        }

        // Obtener un bloqueo exclusivo antes de autenticar.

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

                // Solicitar un nuevo ticket a WSAA.

                $ticket = $this->wsaa->login($service);

                // Almacenar el ticket obtenido.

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
    // NORMALIZAR SERVICIO
    // ==========================================

    private function normalizeService(string $service): string
    {
        $service = trim($service);

        if ($service === '') {
            throw new InvalidArgumentException(
                'Debe indicar el servicio de ARCA.'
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
