<?php

declare(strict_types=1);

namespace Webso\Arca\Billing;

use Webso\Arca\Auth\TicketManager;
use Webso\Arca\Configuration\ArcaConfig;
use Webso\Arca\Transport\SoapClientFactory;

final class WsfeClient
{
    private readonly WsfeConnection $connection;

    private readonly VoucherParameters $parameters;

    private readonly VoucherQuery $query;

    private readonly VoucherAuthorization $authorization;

    // ==========================================
    // CONSTRUCTOR
    // ==========================================

    public function __construct(
        ArcaConfig $config,
        TicketManager $ticketManager,
        ?SoapClientFactory $soapFactory = null,
    ) {
        $this->connection = new WsfeConnection(
            config: $config,
            ticketManager: $ticketManager,
            soapFactory: $soapFactory,
        );

        $this->parameters = new VoucherParameters(
            $this->connection,
        );

        $this->query = new VoucherQuery(
            $this->connection,
        );

        $this->authorization = new VoucherAuthorization(
            $this->connection,
        );
    }

    // ==========================================
    // ACCESO A MÓDULOS
    // ==========================================

    public function parameters(): VoucherParameters
    {
        return $this->parameters;
    }

    public function query(): VoucherQuery
    {
        return $this->query;
    }

    public function authorization(): VoucherAuthorization
    {
        return $this->authorization;
    }

    // ==========================================
    // ESTADO DE LOS SERVIDORES
    // FEDummy
    // ==========================================

    public function dummy(): array
    {
        $result = $this->connection->call('FEDummy');

        return [
            'app_server' => (string) ($result->AppServer ?? ''),
            'db_server' => (string) ($result->DbServer ?? ''),
            'auth_server' => (string) ($result->AuthServer ?? ''),
        ];
    }

    public function isAvailable(): bool
    {
        $status = $this->dummy();

        return $status['app_server'] === 'OK'
            && $status['db_server'] === 'OK'
            && $status['auth_server'] === 'OK';
    }

    // ==========================================
    // TIPOS DE COMPROBANTES
    // ==========================================

    public function getVoucherTypes(): array
    {
        return $this->parameters->getVoucherTypes();
    }

    // ==========================================
    // TIPOS DE DOCUMENTOS
    // ==========================================

    public function getDocumentTypes(): array
    {
        return $this->parameters->getDocumentTypes();
    }

    // ==========================================
    // TIPOS DE IVA
    // ==========================================

    public function getVatTypes(): array
    {
        return $this->parameters->getVatTypes();
    }

    // ==========================================
    // TIPOS DE CONCEPTOS
    // ==========================================

    public function getConceptTypes(): array
    {
        return $this->parameters->getConceptTypes();
    }

    // ==========================================
    // MONEDAS
    // ==========================================

    public function getCurrencies(): array
    {
        return $this->parameters->getCurrencies();
    }

    // ==========================================
    // PUNTOS DE VENTA
    // ==========================================

    public function getPointsOfSale(): array
    {
        return $this->parameters->getPointsOfSale();
    }

    // ==========================================
    // TIPOS DE TRIBUTOS
    // ==========================================

    public function getTaxTypes(): array
    {
        return $this->parameters->getTaxTypes();
    }

    // ==========================================
    // TIPOS DE DATOS OPCIONALES
    // ==========================================

    public function getOptionalTypes(): array
    {
        return $this->parameters->getOptionalTypes();
    }

    // ==========================================
    // CONDICIONES DE IVA DEL RECEPTOR
    // ==========================================

    public function getReceiverVatConditions(
        ?string $voucherClass = null,
    ): array {
        return $this->parameters->getReceiverVatConditions(
            $voucherClass,
        );
    }

    // ==========================================
    // COTIZACIÓN DE MONEDA
    // ==========================================

    public function getCurrencyQuotation(
        string $currencyId,
    ): array {
        return $this->parameters->getCurrencyQuotation(
            $currencyId,
        );
    }

    // ==========================================
    // MÁXIMO DE COMPROBANTES POR SOLICITUD
    // ==========================================

    public function getMaxVouchersPerRequest(): int
    {
        return $this->parameters->getMaxVouchersPerRequest();
    }

    // ==========================================
    // ÚLTIMO COMPROBANTE AUTORIZADO
    // ==========================================

    public function getLastVoucher(
        int $pointOfSale,
        int $voucherType,
    ): int {
        return $this->query->getLastVoucher(
            $pointOfSale,
            $voucherType,
        );
    }

    // ==========================================
    // PRÓXIMO NÚMERO DE COMPROBANTE
    // ==========================================

    public function getNextVoucherNumber(
        int $pointOfSale,
        int $voucherType,
    ): int {
        return $this->query->getNextVoucherNumber(
            $pointOfSale,
            $voucherType,
        );
    }

    // ==========================================
    // CONSULTAR COMPROBANTE
    // ==========================================

    public function getVoucher(
        int $pointOfSale,
        int $voucherType,
        int $voucherNumber,
    ): ?array {
        return $this->query->getVoucher(
            $pointOfSale,
            $voucherType,
            $voucherNumber,
        );
    }

    // ==========================================
    // COMPROBAR EXISTENCIA DE COMPROBANTE
    // ==========================================

    public function voucherExists(
        int $pointOfSale,
        int $voucherType,
        int $voucherNumber,
    ): bool {
        return $this->query->voucherExists(
            $pointOfSale,
            $voucherType,
            $voucherNumber,
        );
    }

    // ==========================================
    // EMITIR COMPROBANTE ELECTRÓNICO
    // FECAESolicitar
    // ==========================================

    public function createVoucher(array $data): array
    {
        return $this->authorization->createVoucher(
            $data,
        );
    }

    // ==========================================
    // INFORMACIÓN DE DEPURACIÓN
    // ==========================================

    public function __debugInfo(): array
    {
        return [
            'connection' => $this->connection->__debugInfo(),
        ];
    }
}
