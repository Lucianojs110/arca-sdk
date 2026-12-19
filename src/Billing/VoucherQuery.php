<?php

declare(strict_types=1);

namespace Webso\Arca\Billing;

use Webso\Arca\Exceptions\ValidationException;
use Webso\Arca\Exceptions\WebServiceException;

final readonly class VoucherQuery
{
    private const SERVICE = 'wsfe';

    private const VOUCHER_NOT_FOUND = 602;

    // ==========================================
    // CONSTRUCTOR
    // ==========================================

    public function __construct(
        private WsfeConnection $connection,
    ) {}

    // ==========================================
    // ÚLTIMO COMPROBANTE AUTORIZADO
    // FECompUltimoAutorizado
    // ==========================================

    public function getLastVoucher(
        int $pointOfSale,
        int $voucherType,
    ): int {

        $this->validatePointOfSale($pointOfSale);

        $this->validateVoucherType($voucherType);

        $result = $this->connection->authenticatedCall(
            method: 'FECompUltimoAutorizado',
            parameters: [
                'PtoVta' => $pointOfSale,
                'CbteTipo' => $voucherType,
            ],
        );

        if (
            !isset($result->CbteNro)
            || !$this->isValidInteger($result->CbteNro)
        ) {
            throw new WebServiceException(
                message: 'ARCA no devolvió un número '
                    . 'de comprobante válido.',
                service: self::SERVICE,
                operation: 'FECompUltimoAutorizado',
                errors: $this->connection->errors($result),
                events: $this->connection->events($result),
            );
        }

        return (int) $result->CbteNro;
    }

    // ==========================================
    // PRÓXIMO NÚMERO DE COMPROBANTE
    // ==========================================

    public function getNextVoucherNumber(
        int $pointOfSale,
        int $voucherType,
    ): int {

        $lastVoucher = $this->getLastVoucher(
            $pointOfSale,
            $voucherType,
        );

        if ($lastVoucher >= PHP_INT_MAX) {
            throw new ValidationException(
                'No se puede generar el próximo número de comprobante.',
                ValidationException::INVALID_VOUCHER_NUMBER,
            );
        }

        return $lastVoucher + 1;
    }

    // ==========================================
    // CONSULTAR COMPROBANTE
    // FECompConsultar
    // ==========================================

    public function getVoucher(
        int $pointOfSale,
        int $voucherType,
        int $voucherNumber,
    ): ?array {

        $this->validatePointOfSale($pointOfSale);

        $this->validateVoucherType($voucherType);

        $this->validateVoucherNumber($voucherNumber);

        $result = $this->connection->authenticatedCall(
            method: 'FECompConsultar',
            parameters: [
                'FeCompConsReq' => [
                    'CbteTipo' => $voucherType,
                    'CbteNro' => $voucherNumber,
                    'PtoVta' => $pointOfSale,
                ],
            ],
            allowedErrorCodes: [
                self::VOUCHER_NOT_FOUND,
            ],
        );

        // ==========================================
        // COMPROBANTE INEXISTENTE
        // ==========================================

        if (
            $this->connection->hasErrorCode(
                $result,
                self::VOUCHER_NOT_FOUND,
            )
        ) {
            if (isset($result->ResultGet)) {
                throw new WebServiceException(
                    message: 'ARCA devolvió datos del comprobante '
                        . 'junto con un error de inexistencia.',
                    service: self::SERVICE,
                    operation: 'FECompConsultar',
                    errors: $this->connection->errors($result),
                    events: $this->connection->events($result),
                );
            }

            return null;
        }

        // ==========================================
        // VALIDAR RESPUESTA
        // ==========================================

        if (
            !isset($result->ResultGet)
            || !is_object($result->ResultGet)
        ) {
            throw new WebServiceException(
                message: 'ARCA no devolvió los datos del comprobante.',
                service: self::SERVICE,
                operation: 'FECompConsultar',
                errors: $this->connection->errors($result),
                events: $this->connection->events($result),
            );
        }

        $voucher = $this->connection->toArray(
            $result->ResultGet
        );

        // ==========================================
        // VALIDAR IDENTIDAD DEL COMPROBANTE
        // ==========================================

        $this->validateResponseIdentity(
            voucher: $voucher,
            pointOfSale: $pointOfSale,
            voucherType: $voucherType,
            voucherNumber: $voucherNumber,
            result: $result,
        );

        return $voucher;
    }

    // ==========================================
    // COMPROBAR EXISTENCIA DE COMPROBANTE
    // ==========================================

    public function voucherExists(
        int $pointOfSale,
        int $voucherType,
        int $voucherNumber,
    ): bool {

        return $this->getVoucher(
            $pointOfSale,
            $voucherType,
            $voucherNumber,
        ) !== null;
    }

    // ==========================================
    // VALIDAR IDENTIDAD DE LA RESPUESTA
    // ==========================================

    private function validateResponseIdentity(
        array $voucher,
        int $pointOfSale,
        int $voucherType,
        int $voucherNumber,
        object $result,
    ): void {

        $expected = [
            'PtoVta' => $pointOfSale,
            'CbteTipo' => $voucherType,
        ];

        foreach ($expected as $field => $value) {
            if (
                !isset($voucher[$field])
                || !$this->isValidInteger($voucher[$field])
                || (int) $voucher[$field] !== $value
            ) {
                throw new WebServiceException(
                    message: "El campo {$field} del comprobante "
                        . 'consultado no coincide con la solicitud.',
                    service: self::SERVICE,
                    operation: 'FECompConsultar',
                    errors: $this->connection->errors($result),
                    events: $this->connection->events($result),
                );
            }
        }

        // El número consultado debe pertenecer al rango
        // de comprobantes devuelto por ARCA.

        if (
            !isset(
                $voucher['CbteDesde'],
                $voucher['CbteHasta'],
            )
            || !$this->isValidInteger($voucher['CbteDesde'])
            || !$this->isValidInteger($voucher['CbteHasta'])
            || (int) $voucher['CbteDesde'] <= 0
            || (int) $voucher['CbteDesde']
            > (int) $voucher['CbteHasta']
            || $voucherNumber < (int) $voucher['CbteDesde']
            || $voucherNumber > (int) $voucher['CbteHasta']
        ) {
            throw new WebServiceException(
                message: 'El número del comprobante devuelto '
                    . 'por ARCA no coincide con la consulta.',
                service: self::SERVICE,
                operation: 'FECompConsultar',
                errors: $this->connection->errors($result),
                events: $this->connection->events($result),
            );
        }
    }

    // ==========================================
    // VALIDAR ENTERO NO NEGATIVO
    // ==========================================

    private function isValidInteger(mixed $value): bool
    {
        if (!is_int($value) && !is_string($value)) {
            return false;
        }

        if (!preg_match('/\A[0-9]+\z/', (string) $value)) {
            return false;
        }

        $normalized = ltrim((string) $value, '0');

        if ($normalized === '') {
            $normalized = '0';
        }

        return filter_var(
            $normalized,
            FILTER_VALIDATE_INT,
            [
                'options' => [
                    'min_range' => 0,
                ],
            ],
        ) !== false;
    }

    // ==========================================
    // VALIDAR PUNTO DE VENTA
    // ==========================================

    private function validatePointOfSale(
        int $pointOfSale,
    ): void {

        if ($pointOfSale <= 0) {
            throw new ValidationException(
                'El punto de venta debe ser mayor que cero.',
                ValidationException::INVALID_POINT_OF_SALE,
            );
        }
    }

    // ==========================================
    // VALIDAR TIPO DE COMPROBANTE
    // ==========================================

    private function validateVoucherType(
        int $voucherType,
    ): void {

        if ($voucherType <= 0) {
            throw new ValidationException(
                'El tipo de comprobante debe ser mayor que cero.',
                ValidationException::INVALID_VOUCHER_TYPE,
            );
        }
    }

    // ==========================================
    // VALIDAR NÚMERO DE COMPROBANTE
    // ==========================================

    private function validateVoucherNumber(
        int $voucherNumber,
    ): void {

        if ($voucherNumber <= 0) {
            throw new ValidationException(
                'El número de comprobante debe ser mayor que cero.',
                ValidationException::INVALID_VOUCHER_NUMBER,
            );
        }
    }
}
