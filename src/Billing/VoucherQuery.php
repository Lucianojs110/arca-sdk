<?php

declare(strict_types=1);

namespace Webso\Arca\Billing;

use InvalidArgumentException;
use RuntimeException;

final readonly class VoucherQuery
{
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
            || !is_numeric($result->CbteNro)
            || (int) $result->CbteNro < 0
        ) {
            throw new RuntimeException(
                'ARCA no devolvió un número de comprobante válido.'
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
        return $this->getLastVoucher(
            $pointOfSale,
            $voucherType,
        ) + 1;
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
            allowedErrorCodes: [602],
        );

        if ($this->connection->hasErrorCode($result, 602)) {
            return null;
        }

        if (
            !isset($result->ResultGet)
            || !is_object($result->ResultGet)
        ) {
            throw new RuntimeException(
                'ARCA no devolvió los datos del comprobante.'
            );
        }

        return $this->connection->toArray(
            $result->ResultGet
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
        return $this->getVoucher(
            $pointOfSale,
            $voucherType,
            $voucherNumber,
        ) !== null;
    }

    // ==========================================
    // VALIDAR PUNTO DE VENTA
    // ==========================================

    private function validatePointOfSale(
        int $pointOfSale,
    ): void {
        if ($pointOfSale <= 0) {
            throw new InvalidArgumentException(
                'El punto de venta debe ser mayor que cero.'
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
            throw new InvalidArgumentException(
                'El tipo de comprobante debe ser mayor que cero.'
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
            throw new InvalidArgumentException(
                'El número de comprobante debe ser mayor que cero.'
            );
        }
    }
}
