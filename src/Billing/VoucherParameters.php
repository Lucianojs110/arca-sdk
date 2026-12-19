<?php

declare(strict_types=1);

namespace Webso\Arca\Billing;

use Webso\Arca\Exceptions\ValidationException;
use Webso\Arca\Exceptions\WebServiceException;

final readonly class VoucherParameters
{
    private const SERVICE = 'wsfe';

    private const NO_RESULTS = 602;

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
            allowedErrorCodes: $allowEmpty
                ? [self::NO_RESULTS]
                : [],
        );

        // ==========================================
        // CONSULTA SIN RESULTADOS
        // ==========================================

        if (
            $allowEmpty
            && $this->connection->hasErrorCode(
                $result,
                self::NO_RESULTS,
            )
        ) {
            return [];
        }

        // ==========================================
        // VALIDAR RESPUESTA
        // ==========================================

        if (
            !isset($result->ResultGet)
            || !is_object($result->ResultGet)
        ) {
            $this->invalidResponse(
                method: $method,
                result: $result,
                message: "Respuesta sin ResultGet en {$method}.",
            );
        }

        try {
            $items = $this->connection->normalizeList(
                $result->ResultGet->{$resultItem} ?? null
            );
        } catch (WebServiceException $exception) {
            throw new WebServiceException(
                message: "Formato de parámetros inválido en {$method}.",
                service: self::SERVICE,
                operation: $method,
                errors: $this->connection->errors($result),
                events: $this->connection->events($result),
                previous: $exception,
            );
        }

        $items = $this->connection->toArray($items);

        // ==========================================
        // VALIDAR ELEMENTOS DEVUELTOS
        // ==========================================

        foreach ($items as $item) {
            if (!is_array($item) || $item === []) {
                $this->invalidResponse(
                    method: $method,
                    result: $result,
                    message: "ARCA devolvió un parámetro inválido "
                        . "en {$method}.",
                );
            }
        }

        return $items;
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
            $voucherClass = strtoupper(
                trim($voucherClass)
            );

            if ($voucherClass === '') {
                throw new ValidationException(
                    'La clase de comprobante no puede estar vacía.',
                    ValidationException::INVALID_VOUCHER_TYPE,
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
            throw new ValidationException(
                'Debe indicar el código de moneda.',
                ValidationException::REQUIRED_FIELD,
            );
        }

        if (!preg_match('/\A[A-Z0-9]{3}\z/', $currencyId)) {
            throw new ValidationException(
                'El código de moneda no tiene un formato válido.',
                ValidationException::INVALID_CURRENCY,
            );
        }

        $result = $this->connection->authenticatedCall(
            method: 'FEParamGetCotizacion',
            parameters: [
                'MonId' => $currencyId,
            ],
        );

        // ==========================================
        // VALIDAR RESPUESTA
        // ==========================================

        if (
            !isset($result->ResultGet)
            || !is_object($result->ResultGet)
        ) {
            $this->invalidResponse(
                method: 'FEParamGetCotizacion',
                result: $result,
                message: 'ARCA no devolvió la cotización solicitada.',
            );
        }

        $quotation = $this->connection->toArray(
            $result->ResultGet
        );

        // ==========================================
        // VALIDAR MONEDA DEVUELTA
        // ==========================================

        if (
            !isset($quotation['MonId'])
            || $quotation['MonId'] !== $currencyId
        ) {
            $this->invalidResponse(
                method: 'FEParamGetCotizacion',
                result: $result,
                message: 'La moneda devuelta por ARCA '
                    . 'no coincide con la solicitada.',
            );
        }

        // ==========================================
        // VALIDAR VALOR DE COTIZACIÓN
        // ==========================================

        if (
            !isset($quotation['MonCotiz'])
            || !is_numeric($quotation['MonCotiz'])
            || !is_finite((float) $quotation['MonCotiz'])
            || (float) $quotation['MonCotiz'] <= 0
        ) {
            $this->invalidResponse(
                method: 'FEParamGetCotizacion',
                result: $result,
                message: 'ARCA devolvió una cotización inválida.',
            );
        }

        return $quotation;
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

        $quantity = $result->RegXReq ?? null;

        if (
            (!is_int($quantity) && !is_string($quantity))
            || filter_var(
                $quantity,
                FILTER_VALIDATE_INT,
                [
                    'options' => [
                        'min_range' => 1,
                    ],
                ],
            ) === false
        ) {
            $this->invalidResponse(
                method: 'FECompTotXRequest',
                result: $result,
                message: 'ARCA no devolvió una cantidad máxima válida.',
            );
        }

        return (int) $quantity;
    }

    // ==========================================
    // PROCESAR RESPUESTA INVÁLIDA
    // ==========================================

    private function invalidResponse(
        string $method,
        object $result,
        string $message,
    ): never {

        throw new WebServiceException(
            message: $message,
            service: self::SERVICE,
            operation: $method,
            errors: $this->connection->errors($result),
            events: $this->connection->events($result),
        );
    }
}
