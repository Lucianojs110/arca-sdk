<?php

declare(strict_types=1);

namespace Webso\Arca\Configuration;

final readonly class ServiceEndpoints
{
    // ==========================================
    // WSAA - AUTENTICACIÓN
    // ==========================================

    private const WSAA_HOMOLOGATION =
    'https://wsaahomo.afip.gov.ar/ws/services/LoginCms';

    private const WSAA_PRODUCTION =
    'https://wsaa.afip.gov.ar/ws/services/LoginCms';

    // ==========================================
    // WSFEV1 - FACTURACIÓN ELECTRÓNICA
    // ==========================================

    private const WSFE_HOMOLOGATION =
    'https://wswhomo.afip.gov.ar/wsfev1/service.asmx';

    private const WSFE_PRODUCTION =
    'https://servicios1.afip.gov.ar/wsfev1/service.asmx';

    // ==========================================
    // PADRÓN - CONSTANCIA DE INSCRIPCIÓN
    // ==========================================

    private const PADRON_HOMOLOGATION =
    'https://awshomo.afip.gov.ar/sr-padron/webservices/personaServiceA5';

    private const PADRON_PRODUCTION =
    'https://aws.afip.gov.ar/sr-padron/webservices/personaServiceA5';

    // ==========================================
    // CONSTRUCTOR
    // ==========================================

    public function __construct(
        private ArcaConfig $config,
    ) {}

    // ==========================================
    // WSAA
    // ==========================================

    public function wsaa(): string
    {
        return $this->config->isProduction()
            ? self::WSAA_PRODUCTION
            : self::WSAA_HOMOLOGATION;
    }

    public function wsaaWsdl(): string
    {
        return $this->wsaa() . '?WSDL';
    }

    // ==========================================
    // WSFEV1
    // ==========================================

    public function wsfe(): string
    {
        return $this->config->isProduction()
            ? self::WSFE_PRODUCTION
            : self::WSFE_HOMOLOGATION;
    }

    public function wsfeWsdl(): string
    {
        return $this->wsfe() . '?WSDL';
    }

    // ==========================================
    // PADRÓN - CONSTANCIA DE INSCRIPCIÓN
    // ==========================================

    public function padron(): string
    {
        return $this->config->isProduction()
            ? self::PADRON_PRODUCTION
            : self::PADRON_HOMOLOGATION;
    }

    public function padronWsdl(): string
    {
        return $this->padron() . '?WSDL';
    }
}
