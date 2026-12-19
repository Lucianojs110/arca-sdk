<?php

declare(strict_types=1);

namespace Webso\Arca\Billing;

use JsonException;
use Webso\Arca\Exceptions\ValidationException;

final readonly class VoucherQr
{
    private const BASE_URL = 'https://www.arca.gob.ar/fe/qr/';

    private const VERSION = 1;

    // ==========================================
    // CONSTRUCTOR
    // ==========================================

    public function __construct(
        private string $cuit,
    ) {
        if (!preg_match('/\A[0-9]{11}\z/', $this->cuit)) {
            throw new ValidationException(
                'El CUIT del emisor debe contener 11 dígitos.',
                ValidationException::INVALID_DOCUMENT,
            );
        }

        if (PHP_INT_SIZE < 8) {
            throw new ValidationException(
                'La generación del QR requiere PHP de 64 bits.',
                ValidationException::INVALID_CONFIGURATION,
            );
        }
    }

    // ==========================================
    // GENERAR DATOS FISCALES DEL QR
    // ==========================================

    public function getData(array $voucher): array
    {
        $this->validate($voucher);

        return [
            'ver' => self::VERSION,

            'fecha' => $this->formatDate(
                $voucher['CbteFch']
            ),

            'cuit' => (int) $this->cuit,

            'ptoVta' => (int) $voucher['PtoVta'],

            'tipoCmp' => (int) $voucher['CbteTipo'],

            'nroCmp' => (int) $voucher['CbteDesde'],

            'importe' => round(
                (float) $voucher['ImpTotal'],
                2,
            ),

            'moneda' => $voucher['MonId'],

            'ctz' => round(
                (float) $voucher['MonCotiz'],
                6,
            ),

            'tipoDocRec' => (int) $voucher['DocTipo'],

            'nroDocRec' => (int) $voucher['DocNro'],

            'tipoCodAut' => 'E',

            'codAut' => (int) $voucher['CodAutorizacion'],
        ];
    }

    // ==========================================
    // GENERAR JSON
    // ==========================================

    public function getJson(array $voucher): string
    {
        $data = $this->getData($voucher);

        try {
            return json_encode(
                $data,
                JSON_THROW_ON_ERROR
                    | JSON_PRESERVE_ZERO_FRACTION,
            );
        } catch (JsonException $exception) {
            throw new ValidationException(
                'No se pudieron codificar los datos fiscales del QR.',
                ValidationException::INVALID_QR_DATA,
                $exception,
            );
        }
    }

    // ==========================================
    // GENERAR BASE64
    // ==========================================

    public function getBase64(array $voucher): string
    {
        return base64_encode(
            $this->getJson($voucher)
        );
    }

    // ==========================================
    // GENERAR URL FISCAL
    // ==========================================

    public function getUrl(array $voucher): string
    {
        return self::BASE_URL
            . '?p='
            . rawurlencode(
                $this->getBase64($voucher)
            );
    }

    // ==========================================
    // VALIDAR DATOS DEL COMPROBANTE
    // ==========================================

    private function validate(array $voucher): void
    {
        $required = [
            'CbteFch',
            'PtoVta',
            'CbteTipo',
            'CbteDesde',
            'CbteHasta',
            'ImpTotal',
            'MonId',
            'MonCotiz',
            'DocTipo',
            'DocNro',
            'Resultado',
            'EmisionTipo',
            'CodAutorizacion',
        ];

        foreach ($required as $field) {
            if (
                !array_key_exists($field, $voucher)
                || $voucher[$field] === null
                || $voucher[$field] === ''
            ) {
                throw new ValidationException(
                    "Falta el campo requerido: {$field}.",
                    ValidationException::REQUIRED_FIELD,
                );
            }
        }

        // ==========================================
        // VALIDAR AUTORIZACIÓN
        // ==========================================

        if ($voucher['Resultado'] !== 'A') {
            throw new ValidationException(
                'El comprobante no está autorizado.',
                ValidationException::INVALID_QR_DATA,
            );
        }

        // Actualmente el SDK trabaja con CAE.

        if ($voucher['EmisionTipo'] !== 'CAE') {
            throw new ValidationException(
                'El comprobante debe estar autorizado mediante CAE.',
                ValidationException::INVALID_QR_DATA,
            );
        }

        // ==========================================
        // VALIDAR CÓDIGO DE AUTORIZACIÓN
        // ==========================================

        if (
            (!is_string($voucher['CodAutorizacion'])
                && !is_int($voucher['CodAutorizacion']))
            || !preg_match(
                '/\A[0-9]{14}\z/',
                (string) $voucher['CodAutorizacion'],
            )
            || (int) $voucher['CodAutorizacion'] <= 0
        ) {
            throw new ValidationException(
                'El CAE debe contener 14 dígitos y ser válido.',
                ValidationException::INVALID_QR_DATA,
            );
        }

        // ==========================================
        // VALIDAR PUNTO DE VENTA
        // ==========================================

        $this->validateInteger(
            value: $voucher['PtoVta'],
            field: 'PtoVta',
            min: 1,
            max: 99999,
            errorCode: ValidationException::INVALID_POINT_OF_SALE,
        );

        // ==========================================
        // VALIDAR TIPO DE COMPROBANTE
        // ==========================================

        $this->validateInteger(
            value: $voucher['CbteTipo'],
            field: 'CbteTipo',
            min: 1,
            max: 999,
            errorCode: ValidationException::INVALID_VOUCHER_TYPE,
        );

        // ==========================================
        // VALIDAR NÚMERO DE COMPROBANTE
        // ==========================================

        $this->validateInteger(
            value: $voucher['CbteDesde'],
            field: 'CbteDesde',
            min: 1,
            max: 99999999,
            errorCode: ValidationException::INVALID_VOUCHER_NUMBER,
        );

        $this->validateInteger(
            value: $voucher['CbteHasta'],
            field: 'CbteHasta',
            min: 1,
            max: 99999999,
            errorCode: ValidationException::INVALID_VOUCHER_NUMBER,
        );

        if (
            (int) $voucher['CbteDesde']
            !== (int) $voucher['CbteHasta']
        ) {
            throw new ValidationException(
                'El QR debe corresponder a un único comprobante.',
                ValidationException::INVALID_VOUCHER_NUMBER,
            );
        }

        // ==========================================
        // VALIDAR DOCUMENTO DEL RECEPTOR
        // ==========================================

        $this->validateInteger(
            value: $voucher['DocTipo'],
            field: 'DocTipo',
            min: 0,
            max: 99,
            errorCode: ValidationException::INVALID_DOCUMENT,
        );

        $this->validateInteger(
            value: $voucher['DocNro'],
            field: 'DocNro',
            min: 0,
            max: PHP_INT_MAX,
            errorCode: ValidationException::INVALID_DOCUMENT,
        );

        // ==========================================
        // VALIDAR IMPORTE TOTAL
        // ==========================================

        if (
            !is_numeric($voucher['ImpTotal'])
            || !is_finite((float) $voucher['ImpTotal'])
            || (float) $voucher['ImpTotal'] < 0
            || round((float) $voucher['ImpTotal'], 2)
            >= 10000000000000
        ) {
            throw new ValidationException(
                'El importe total del comprobante es inválido.',
                ValidationException::INVALID_AMOUNT,
            );
        }

        // ==========================================
        // VALIDAR MONEDA
        // ==========================================

        if (
            !is_string($voucher['MonId'])
            || !preg_match(
                '/\A[A-Z0-9]{3}\z/',
                $voucher['MonId'],
            )
        ) {
            throw new ValidationException(
                'El código de moneda es inválido.',
                ValidationException::INVALID_CURRENCY,
            );
        }

        // ==========================================
        // VALIDAR COTIZACIÓN
        // ==========================================

        if (
            !is_numeric($voucher['MonCotiz'])
            || !is_finite((float) $voucher['MonCotiz'])
            || round((float) $voucher['MonCotiz'], 6) <= 0
            || round((float) $voucher['MonCotiz'], 6)
            >= 10000000000000
        ) {
            throw new ValidationException(
                'La cotización de la moneda es inválida.',
                ValidationException::INVALID_EXCHANGE_RATE,
            );
        }

        if (
            $voucher['MonId'] === 'PES'
            && (float) $voucher['MonCotiz'] !== 1.0
        ) {
            throw new ValidationException(
                'La cotización para pesos argentinos debe ser 1.',
                ValidationException::INVALID_EXCHANGE_RATE,
            );
        }

        // ==========================================
        // VALIDAR FECHA DEL COMPROBANTE
        // ==========================================

        $this->formatDate(
            $voucher['CbteFch']
        );
    }

    // ==========================================
    // VALIDAR ENTEROS
    // ==========================================

    private function validateInteger(
        mixed $value,
        string $field,
        int $min,
        int $max,
        int $errorCode,
    ): void {

        if (
            (!is_int($value) && !is_string($value))
            || !preg_match('/\A[0-9]+\z/', (string) $value)
        ) {
            throw new ValidationException(
                "El campo {$field} debe contener un número entero.",
                $errorCode,
            );
        }

        $normalized = ltrim((string) $value, '0');

        if ($normalized === '') {
            $normalized = '0';
        }

        $valid = filter_var(
            $normalized,
            FILTER_VALIDATE_INT,
            [
                'options' => [
                    'min_range' => $min,
                    'max_range' => $max,
                ],
            ],
        );

        if ($valid === false) {
            throw new ValidationException(
                "El campo {$field} contiene un valor inválido.",
                $errorCode,
            );
        }
    }

    // ==========================================
    // FORMATEAR FECHA YYYY-MM-DD
    // ==========================================

    private function formatDate(mixed $date): string
    {
        if (
            (!is_string($date) && !is_int($date))
            || !preg_match(
                '/\A[0-9]{8}\z/',
                (string) $date,
            )
        ) {
            throw new ValidationException(
                'La fecha debe tener el formato YYYYMMDD.',
                ValidationException::INVALID_DATE,
            );
        }

        $date = (string) $date;

        $year = (int) substr($date, 0, 4);

        $month = (int) substr($date, 4, 2);

        $day = (int) substr($date, 6, 2);

        if (!checkdate($month, $day, $year)) {
            throw new ValidationException(
                'La fecha del comprobante es inválida.',
                ValidationException::INVALID_DATE,
            );
        }

        return sprintf(
            '%04d-%02d-%02d',
            $year,
            $month,
            $day,
        );
    }
}
