<?php

declare(strict_types=1);

namespace Webso\Arca\Billing;

use InvalidArgumentException;
use RuntimeException;

final readonly class VoucherParameters
{
    // ==========================================
    // CONSTRUCTOR
    // ==========================================

    public function __construct(
        private WsfeConnection $connection,
    ) {}

    // ==========================================
    // CONSULTAR PARÁMETROS
    // ==========================================

    private function getParameters(
        string $method,
        string $resultItem,
        array $parameters = [],
        bool $allowEmpty = false,
    ): array {
        $result = $this->connection->authenticatedCall(
            method: $method,
            parameters: $parameters,
            allowedErrorCodes: $allowEmpty ? [602] : [],
        );

        if (
            $allowEmpty
            && $this->connection->hasErrorCode($result, 602)
        ) {
            return [];
        }

        if (
            !isset($result->ResultGet)
            || !is_object($result->ResultGet)
        ) {
            throw new RuntimeException(
                "Respuesta sin ResultGet en {$method}."
            );
        }

        $items = $this->connection->normalizeList(
            $result->ResultGet->{$resultItem} ?? null
        );

        return $this->connection->toArray($items);
    }

    // ==========================================
    // TIPOS DE COMPROBANTES
    // FEParamGetTiposCbte
    // ==========================================

    public function getVoucherTypes(): array
    {
        return $this->getParameters(
            method: 'FEParamGetTiposCbte',
            resultItem: 'CbteTipo',
        );
    }

    // ==========================================
    // TIPOS DE DOCUMENTOS
    // FEParamGetTiposDoc
    // ==========================================

    public function getDocumentTypes(): array
    {
        return $this->getParameters(
            method: 'FEParamGetTiposDoc',
            resultItem: 'DocTipo',
        );
    }

    // ==========================================
    // TIPOS DE IVA
    // FEParamGetTiposIva
    // ==========================================

    public function getVatTypes(): array
    {
        return $this->getParameters(
            method: 'FEParamGetTiposIva',
            resultItem: 'IvaTipo',
        );
    }

    // ==========================================
    // TIPOS DE CONCEPTOS
    // FEParamGetTiposConcepto
    // ==========================================

    public function getConceptTypes(): array
    {
        return $this->getParameters(
            method: 'FEParamGetTiposConcepto',
            resultItem: 'ConceptoTipo',
        );
    }

    // ==========================================
    // TIPOS DE MONEDAS
    // FEParamGetTiposMonedas
    // ==========================================

    public function getCurrencies(): array
    {
        return $this->getParameters(
            method: 'FEParamGetTiposMonedas',
            resultItem: 'Moneda',
        );
    }

    // ==========================================
    // PUNTOS DE VENTA
    // FEParamGetPtosVenta
    // ==========================================

    public function getPointsOfSale(): array
    {
        return $this->getParameters(
            method: 'FEParamGetPtosVenta',
            resultItem: 'PtoVenta',
            allowEmpty: true,
        );
    }

    // ==========================================
    // TIPOS DE TRIBUTOS
    // FEParamGetTiposTributos
    // ==========================================

    public function getTaxTypes(): array
    {
        return $this->getParameters(
            method: 'FEParamGetTiposTributos',
            resultItem: 'TributoTipo',
        );
    }

    // ==========================================
    // TIPOS DE DATOS OPCIONALES
    // FEParamGetTiposOpcional
    // ==========================================

    public function getOptionalTypes(): array
    {
        return $this->getParameters(
            method: 'FEParamGetTiposOpcional',
            resultItem: 'OpcionalTipo',
        );
    }

    // ==========================================
    // CONDICIONES DE IVA DEL RECEPTOR
    // FEParamGetCondicionIvaReceptor
    // ==========================================

    public function getReceiverVatConditions(
        ?string $voucherClass = null,
    ): array {
        $parameters = [];

        if ($voucherClass !== null) {
            $voucherClass = strtoupper(trim($voucherClass));

            if ($voucherClass === '') {
                throw new InvalidArgumentException(
                    'La clase de comprobante no puede estar vacía.'
                );
            }

            $parameters['ClaseCmp'] = $voucherClass;
        }

        return $this->getParameters(
            method: 'FEParamGetCondicionIvaReceptor',
            resultItem: 'CondicionIvaReceptor',
            parameters: $parameters,
        );
    }

    // ==========================================
    // COTIZACIÓN DE MONEDA
    // FEParamGetCotizacion
    // ==========================================

    public function getCurrencyQuotation(
        string $currencyId,
    ): array {
        $currencyId = strtoupper(trim($currencyId));

        if ($currencyId === '') {
            throw new InvalidArgumentException(
                'Debe indicar el código de moneda.'
            );
        }

        $result = $this->connection->authenticatedCall(
            method: 'FEParamGetCotizacion',
            parameters: [
                'MonId' => $currencyId,
            ],
        );

        if (
            !isset($result->ResultGet)
            || !is_object($result->ResultGet)
        ) {
            throw new RuntimeException(
                'ARCA no devolvió la cotización solicitada.'
            );
        }

        return $this->connection->toArray(
            $result->ResultGet
        );
    }

    // ==========================================
    // CANTIDAD MÁXIMA DE REGISTROS POR SOLICITUD
    // FECompTotXRequest
    // ==========================================

    public function getMaxVouchersPerRequest(): int
    {
        $result = $this->connection->authenticatedCall(
            method: 'FECompTotXRequest',
        );

        if (
            !isset($result->RegXReq)
            || !is_numeric($result->RegXReq)
            || (int) $result->RegXReq <= 0
        ) {
            throw new RuntimeException(
                'ARCA no devolvió una cantidad máxima válida.'
            );
        }

        return (int) $result->RegXReq;
    }
}
