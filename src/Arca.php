<?php

declare(strict_types=1);

namespace Webso\Arca;

use SensitiveParameter;
use Webso\Arca\Auth\AccessTicket;
use Webso\Arca\Auth\CertificateManager;
use Webso\Arca\Auth\TicketManager;
use Webso\Arca\Billing\WsfeClient;
use Webso\Arca\Configuration\ArcaConfig;
use Webso\Arca\Contracts\TicketStorageInterface;
use Webso\Arca\Padron\PadronClient;

final class Arca
{
    private readonly ArcaConfig $config;

    private readonly ?TicketStorageInterface $storage;

    private ?TicketManager $ticketManager = null;

    private ?CertificateManager $certificateManager = null;

    private ?WsfeClient $wsfeClient = null;

    private ?PadronClient $padronClient = null;

    // ==========================================
    // CONSTRUCTOR
    // ==========================================

    public function __construct(
        #[SensitiveParameter]
        ArcaConfig|array $config,
        ?TicketStorageInterface $storage = null,
    ) {
        $this->config = $config instanceof ArcaConfig
            ? $config
            : ArcaConfig::fromArray($config);

        $this->storage = $storage;
    }

    // ==========================================
    // CONFIGURACIÓN
    // ==========================================

    public function config(): ArcaConfig
    {
        return $this->config;
    }

    // ==========================================
    // CUIT DEL CONTRIBUYENTE
    // ==========================================

    public function cuit(): string
    {
        return $this->config->cuit;
    }

    // ==========================================
    // ENTORNO
    // ==========================================

    public function environment(): string
    {
        return $this->config->environment();
    }

    public function isProduction(): bool
    {
        return $this->config->isProduction();
    }

    public function isHomologation(): bool
    {
        return $this->config->isHomologation();
    }

    // ==========================================
    // GESTIÓN DE CERTIFICADOS
    // ==========================================

    public function certificates(): CertificateManager
    {
        return $this->certificateManager ??=
            new CertificateManager(
                $this->config,
            );
    }

    // ==========================================
    // GESTIÓN DE TICKETS
    // ==========================================

    public function tickets(): TicketManager
    {
        return $this->ticketManager ??=
            new TicketManager(
                config: $this->config,
                storage: $this->storage,
            );
    }

    // ==========================================
    // OBTENER TICKET DE ACCESO
    // ==========================================

    public function getAccessTicket(
        string $service,
    ): AccessTicket {

        return $this->tickets()->getTicket(
            $service,
        );
    }

    // ==========================================
    // COMPROBAR TICKET VIGENTE
    // ==========================================

    public function hasValidTicket(
        string $service,
    ): bool {

        return $this->tickets()->hasValidTicket(
            $service,
        );
    }

    // ==========================================
    // FACTURACIÓN ELECTRÓNICA - WSFEV1
    // ==========================================

    public function wsfe(): WsfeClient
    {
        return $this->wsfeClient ??=
            new WsfeClient(
                config: $this->config,
                ticketManager: $this->tickets(),
            );
    }

    // ==========================================
    // PADRÓN - CONSTANCIA DE INSCRIPCIÓN
    // ==========================================

    public function padron(): PadronClient
    {
        return $this->padronClient ??=
            new PadronClient(
                config: $this->config,
                ticketManager: $this->tickets(),
            );
    }

    // ==========================================
    // INFORMACIÓN DE DEPURACIÓN
    // ==========================================

    public function __debugInfo(): array
    {
        return [
            'cuit' => $this->cuit(),
            'environment' => $this->environment(),
        ];
    }
}
