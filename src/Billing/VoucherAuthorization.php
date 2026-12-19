<?php

declare(strict_types=1);

namespace Webso\Arca\Billing;

use Webso\Arca\Exceptions\ConnectionException;
use Webso\Arca\Exceptions\ValidationException;
use Webso\Arca\Exceptions\WebServiceException;

final readonly class VoucherAuthorization
{
    // ==========================================
    // CONSTRUCTOR
    // ==========================================

    public function __construct(
        private WsfeConnection $connection,
    ) {}

    // ==========================================
    // AUTORIZAR COMPROBANTE
    // FECAESolicitar
    // ==========================================

    public function createVoucher(array $data): array
    {
        $this->validate($data);

        $pointOfSale = (int) $data['PtoVta'];

        $voucherType = (int) $data['CbteTipo'];

        $detail = $data;

        unset(
            $detail['PtoVta'],
            $detail['CbteTipo'],
        );

        $result = $this->connection->authenticatedCall(
            method: 'FECAESolicitar',
            parameters: [
                'FeCAEReq' => [
                    'FeCabReq' => [
                        'CantReg' => 1,
                        'PtoVta' => $pointOfSale,
                        'CbteTipo' => $voucherType,
                    ],
                    'FeDetReq' => [
                        'FECAEDetRequest' => [
                            $detail,
                        ],
                    ],
                ],
            ],
        );

        try {
            return $this->parseResponse(
                $result,
                $data,
            );
        } catch (WebServiceException $exception) {
            throw new ConnectionException(
                'No se pudo interpretar la respuesta de autorización. '
                    . 'Debe consultar el comprobante antes de reenviarlo.',
                ConnectionException::UNCERTAIN_RESULT,
                $exception,
            );
        }
    }

    // ==========================================
    // PROCESAR RESPUESTA DE AUTORIZACIÓN
    // ==========================================

    private function parseResponse(
        object $result,
        array $request,
    ): array {

        if (
            !isset($result->FeCabResp)
            || !is_object($result->FeCabResp)
        ) {
            $this->uncertainResult(
                'ARCA no devolvió la cabecera de autorización.'
            );
        }

        $header = $this->connection->toArray(
            $result->FeCabResp
        );

        $details = $this->connection->normalizeList(
            $result->FeDetResp->FECAEDetResponse ?? null
        );

        if (count($details) !== 1) {
            $this->uncertainResult(
                'ARCA no devolvió el detalle esperado.'
            );
        }

        $detail = $this->connection->toArray(
            $details[0]
        );

        if (
            !is_array($detail)
            || !isset($detail['Resultado'])
            || !in_array(
                $detail['Resultado'],
                ['A', 'R'],
                true,
            )
        ) {
            $this->uncertainResult(
                'Respuesta de autorización inválida.'
            );
        }

        // ==========================================
        // VERIFICAR IDENTIDAD DEL COMPROBANTE
        // ==========================================

        $this->validateResponseIdentity(
            $header,
            $detail,
            $request,
        );

        // ==========================================
        // OBTENER OBSERVACIONES
        // ==========================================

        $observations = $this->connection->normalizeList(
            $details[0]->Observaciones->Obs ?? null
        );

        // ==========================================
        // RESULTADO DE AUTORIZACIÓN
        // ==========================================

        $approved = $detail['Resultado'] === 'A';

        $cae = (string) ($detail['CAE'] ?? '');

        $expiration = (string) (
            $detail['CAEFchVto'] ?? ''
        );

        // ==========================================
        // VALIDAR CAE Y VENCIMIENTO
        // ==========================================

        if (
            $approved
            && (
                !preg_match('/\A[0-9]{14}\z/', $cae)
                || !$this->isValidDate($expiration)
            )
        ) {
            $this->uncertainResult(
                'ARCA informó una autorización sin CAE '
                    . 'o vencimiento válido.'
            );
        }

        if (!$approved && $cae !== '') {
            $this->uncertainResult(
                'ARCA devolvió un comprobante rechazado '
                    . 'con un código de autorización.'
            );
        }

        // ==========================================
        // DEVOLVER RESULTADO
        // ==========================================

        return [
            'approved' => $approved,

            'result' => $detail['Resultado'],

            'cae' => $approved
                ? $cae
                : null,

            'cae_expiration' => $approved
                ? $expiration
                : null,

            'point_of_sale' => (int) $header['PtoVta'],

            'voucher_type' => (int) $header['CbteTipo'],

            'voucher_number' => (int) $detail['CbteDesde'],

            'voucher_date' => $detail['CbteFch'] ?? null,

            'reprocess' => $header['Reproceso'] ?? null,

            'observations' => $this->connection->toArray(
                $observations
            ),

            'events' => $this->connection->events($result),

            'header' => $header,

            'detail' => $detail,
        ];
    }

    // ==========================================
    // VALIDAR IDENTIDAD DE LA RESPUESTA
    // ==========================================

    private function validateResponseIdentity(
        array $header,
        array $detail,
        array $request,
    ): void {

        $headerFields = [
            'PtoVta',
            'CbteTipo',
        ];

        foreach ($headerFields as $field) {
            if (
                !isset($header[$field])
                || !$this->sameInteger(
                    $header[$field],
                    $request[$field],
                )
            ) {
                $this->uncertainResult(
                    "El campo {$field} de la respuesta "
                        . 'no coincide con la solicitud.'
                );
            }
        }

        $detailFields = [
            'CbteDesde',
            'CbteHasta',
            'Concepto',
            'DocTipo',
            'DocNro',
        ];

        foreach ($detailFields as $field) {
            if (
                !isset($detail[$field])
                || !$this->sameInteger(
                    $detail[$field],
                    $request[$field],
                )
            ) {
                $this->uncertainResult(
                    "El campo {$field} de la respuesta "
                        . 'no coincide con la solicitud.'
                );
            }
        }

        if (
            !isset($header['CantReg'])
            || !$this->sameInteger(
                $header['CantReg'],
                1,
            )
        ) {
            $this->uncertainResult(
                'La cantidad de comprobantes devuelta '
                    . 'por ARCA no es válida.'
            );
        }

        if (
            !isset($header['Resultado'])
            || $header['Resultado'] !== $detail['Resultado']
        ) {
            $this->uncertainResult(
                'El resultado de la cabecera no coincide '
                    . 'con el resultado del comprobante.'
            );
        }

        if (
            $detail['Resultado'] === 'A'
            && (
                !isset($detail['CbteFch'])
                || (string) $detail['CbteFch']
                !== (string) $request['CbteFch']
            )
        ) {
            $this->uncertainResult(
                'La fecha del comprobante autorizado '
                    . 'no coincide con la solicitud.'
            );
        }
    }

    // ==========================================
    // COMPARAR VALORES ENTEROS
    // ==========================================

    private function sameInteger(
        mixed $actual,
        mixed $expected,
    ): bool {

        foreach ([$actual, $expected] as $value) {
            if (
                (!is_int($value) && !is_string($value))
                || !preg_match(
                    '/\A[0-9]+\z/',
                    (string) $value,
                )
            ) {
                return false;
            }
        }

        return ltrim((string) $actual, '0')
            === ltrim((string) $expected, '0');
    }

    // ==========================================
    // RESULTADO INCIERTO
    // ==========================================

    private function uncertainResult(
        string $message
    ): never {

        throw new ConnectionException(
            $message
                . ' No se puede confirmar el resultado '
                . 'de la autorización. Consulte el comprobante '
                . 'antes de volver a enviarlo.',
            ConnectionException::UNCERTAIN_RESULT,
        );
    }

    // ==========================================
    // VALIDAR DATOS DEL COMPROBANTE
    // ==========================================

    private function validate(array $data): void
    {
        $required = [
            'PtoVta',
            'CbteTipo',
            'Concepto',
            'DocTipo',
            'DocNro',
            'CbteDesde',
            'CbteHasta',
            'CbteFch',
            'ImpTotal',
            'ImpTotConc',
            'ImpNeto',
            'ImpOpEx',
            'ImpTrib',
            'ImpIVA',
            'MonId',
            'MonCotiz',
            'CondicionIVAReceptorId',
        ];

        foreach ($required as $field) {
            if (
                !array_key_exists($field, $data)
                || $data[$field] === null
                || $data[$field] === ''
            ) {
                throw new ValidationException(
                    "El campo {$field} es obligatorio.",
                    ValidationException::REQUIRED_FIELD,
                );
            }
        }

        $this->validatePositiveInteger(
            $data,
            'PtoVta',
            ValidationException::INVALID_POINT_OF_SALE,
        );

        $this->validatePositiveInteger(
            $data,
            'CbteTipo',
            ValidationException::INVALID_VOUCHER_TYPE,
        );

        $this->validatePositiveInteger(
            $data,
            'DocTipo',
            ValidationException::INVALID_DOCUMENT,
        );

        $this->validatePositiveInteger(
            $data,
            'CbteDesde',
            ValidationException::INVALID_VOUCHER_NUMBER,
        );

        $this->validatePositiveInteger(
            $data,
            'CbteHasta',
            ValidationException::INVALID_VOUCHER_NUMBER,
        );

        $this->validatePositiveInteger(
            $data,
            'CondicionIVAReceptorId',
            ValidationException::INVALID_VAT,
        );

        if (
            (int) $data['CbteDesde']
            !== (int) $data['CbteHasta']
        ) {
            throw new ValidationException(
                'La solicitud debe contener un único comprobante.',
                ValidationException::INVALID_VOUCHER_NUMBER,
            );
        }

        if (
            (!is_int($data['Concepto'])
                && !is_string($data['Concepto']))
            || !in_array(
                (string) $data['Concepto'],
                ['1', '2', '3'],
                true,
            )
        ) {
            throw new ValidationException(
                'El concepto debe ser 1, 2 o 3.',
                ValidationException::INVALID_FIELD,
            );
        }

        if (
            (!is_int($data['DocNro'])
                && !is_string($data['DocNro']))
            || !preg_match(
                '/\A[0-9]{1,11}\z/',
                (string) $data['DocNro'],
            )
        ) {
            throw new ValidationException(
                'El número de documento no es válido.',
                ValidationException::INVALID_DOCUMENT,
            );
        }

        $this->validateDate(
            $data['CbteFch'],
            'CbteFch',
        );

        $this->validateAmounts($data);

        if (
            !is_numeric($data['MonCotiz'])
            || !is_finite((float) $data['MonCotiz'])
            || (float) $data['MonCotiz'] <= 0
        ) {
            throw new ValidationException(
                'La cotización debe ser mayor que cero.',
                ValidationException::INVALID_EXCHANGE_RATE,
            );
        }

        if (
            !is_string($data['MonId'])
            || !preg_match(
                '/\A[A-Z0-9]{3}\z/',
                $data['MonId'],
            )
        ) {
            throw new ValidationException(
                'El código de moneda no es válido.',
                ValidationException::INVALID_CURRENCY,
            );
        }

        $this->validateServiceDates($data);
    }

    // ==========================================
    // VALIDAR ENTEROS POSITIVOS
    // ==========================================

    private function validatePositiveInteger(
        array $data,
        string $field,
        int $errorCode,
    ): void {

        if (
            (!is_int($data[$field])
                && !is_string($data[$field]))
            || filter_var(
                $data[$field],
                FILTER_VALIDATE_INT,
                [
                    'options' => [
                        'min_range' => 1,
                    ],
                ],
            ) === false
        ) {
            throw new ValidationException(
                "El campo {$field} debe ser un entero positivo.",
                $errorCode,
            );
        }
    }

    // ==========================================
    // VALIDAR IMPORTES
    // ==========================================

    private function validateAmounts(array $data): void
    {
        $fields = [
            'ImpTotal',
            'ImpTotConc',
            'ImpNeto',
            'ImpOpEx',
            'ImpTrib',
            'ImpIVA',
        ];

        $amounts = [];

        foreach ($fields as $field) {
            if (
                !is_numeric($data[$field])
                || !is_finite((float) $data[$field])
                || (float) $data[$field] < 0
            ) {
                throw new ValidationException(
                    "El importe {$field} no es válido.",
                    ValidationException::INVALID_AMOUNT,
                );
            }

            $amounts[$field] = (float) $data[$field];
        }

        $calculated = round(
            $amounts['ImpTotConc']
                + $amounts['ImpNeto']
                + $amounts['ImpOpEx']
                + $amounts['ImpTrib']
                + $amounts['ImpIVA'],
            2,
        );

        $total = round(
            $amounts['ImpTotal'],
            2,
        );

        if (
            !is_finite($calculated)
            || abs($total - $calculated) > 0.00001
        ) {
            throw new ValidationException(
                'El importe total no coincide con '
                    . 'la suma de los importes parciales.',
                ValidationException::INVALID_AMOUNT,
            );
        }
    }

    // ==========================================
    // VALIDAR FECHAS DE SERVICIOS
    // ==========================================

    private function validateServiceDates(
        array $data,
    ): void {

        $concept = (int) $data['Concepto'];

        if ($concept === 1) {
            return;
        }

        $fields = [
            'FchServDesde',
            'FchServHasta',
            'FchVtoPago',
        ];

        foreach ($fields as $field) {
            if (empty($data[$field])) {
                throw new ValidationException(
                    "El campo {$field} es obligatorio "
                        . 'para comprobantes de servicios.',
                    ValidationException::REQUIRED_FIELD,
                );
            }

            $this->validateDate(
                $data[$field],
                $field,
            );
        }

        if (
            (string) $data['FchServDesde']
            > (string) $data['FchServHasta']
        ) {
            throw new ValidationException(
                'La fecha inicial del servicio no puede '
                    . 'ser posterior a la fecha final.',
                ValidationException::INVALID_DATE,
            );
        }
    }

    // ==========================================
    // VALIDAR FECHA YYYYMMDD
    // ==========================================

    private function validateDate(
        mixed $value,
        string $field,
    ): void {

        if (
            (!is_string($value) && !is_int($value))
            || !$this->isValidDate((string) $value)
        ) {
            throw new ValidationException(
                "El campo {$field} debe contener "
                    . 'una fecha válida en formato YYYYMMDD.',
                ValidationException::INVALID_DATE,
            );
        }
    }

    // ==========================================
    // COMPROBAR FORMATO Y VALIDEZ DE FECHA
    // ==========================================

    private function isValidDate(string $value): bool
    {
        return preg_match(
            '/\A[0-9]{8}\z/',
            $value,
        ) === 1
            && checkdate(
                (int) substr($value, 4, 2),
                (int) substr($value, 6, 2),
                (int) substr($value, 0, 4),
            );
    }
}
