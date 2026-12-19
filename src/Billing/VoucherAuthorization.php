<?php

declare(strict_types=1);

namespace Webso\Arca\Billing;

use InvalidArgumentException;
use RuntimeException;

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

        return $this->parseResponse($result);
    }

    // ==========================================
    // PROCESAR RESPUESTA DE AUTORIZACIÓN
    // ==========================================

    private function parseResponse(object $result): array
    {
        if (
            !isset($result->FeCabResp)
            || !is_object($result->FeCabResp)
        ) {
            throw new RuntimeException(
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
            throw new RuntimeException(
                'ARCA no devolvió el detalle esperado.'
            );
        }

        $detail = $this->connection->toArray(
            $details[0]
        );

        if (
            !is_array($detail)
            || !isset($detail['Resultado'])
        ) {
            throw new RuntimeException(
                'Respuesta de autorización inválida.'
            );
        }

        $observations = $this->connection->normalizeList(
            $details[0]->Observaciones->Obs ?? null
        );

        $approved = $detail['Resultado'] === 'A';

        $cae = (string) ($detail['CAE'] ?? '');

        $expiration = (string) (
            $detail['CAEFchVto'] ?? ''
        );

        if (
            $approved
            && (
                !preg_match('/^\d{14}$/D', $cae)
                || !preg_match('/^\d{8}$/D', $expiration)
            )
        ) {
            throw new RuntimeException(
                'ARCA informó una autorización sin CAE '
                    . 'o vencimiento válido. Consulte el comprobante.'
            );
        }

        return [
            'approved' => $approved,
            'result' => $detail['Resultado'],
            'cae' => $cae !== '' ? $cae : null,
            'cae_expiration' => $expiration !== ''
                ? $expiration
                : null,
            'point_of_sale' => (int) ($header['PtoVta'] ?? 0),
            'voucher_type' => (int) ($header['CbteTipo'] ?? 0),
            'voucher_number' => (int) ($detail['CbteDesde'] ?? 0),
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
                throw new InvalidArgumentException(
                    "El campo {$field} es obligatorio."
                );
            }
        }

        $this->validatePositiveInteger(
            $data,
            'PtoVta',
        );

        $this->validatePositiveInteger(
            $data,
            'CbteTipo',
        );

        $this->validatePositiveInteger(
            $data,
            'DocTipo',
        );

        $this->validatePositiveInteger(
            $data,
            'CbteDesde',
        );

        $this->validatePositiveInteger(
            $data,
            'CbteHasta',
        );

        $this->validatePositiveInteger(
            $data,
            'CondicionIVAReceptorId',
        );

        if (
            (int) $data['CbteDesde']
            !== (int) $data['CbteHasta']
        ) {
            throw new InvalidArgumentException(
                'La solicitud debe contener un único comprobante.'
            );
        }

        if (
            !in_array(
                (string) $data['Concepto'],
                ['1', '2', '3'],
                true,
            )
        ) {
            throw new InvalidArgumentException(
                'El concepto debe ser 1, 2 o 3.'
            );
        }

        if (
            !preg_match(
                '/^\d{1,11}$/D',
                (string) $data['DocNro'],
            )
        ) {
            throw new InvalidArgumentException(
                'El número de documento no es válido.'
            );
        }

        $this->validateDate(
            (string) $data['CbteFch'],
            'CbteFch',
        );

        $this->validateAmounts($data);

        if (
            !is_numeric($data['MonCotiz'])
            || !is_finite((float) $data['MonCotiz'])
            || (float) $data['MonCotiz'] <= 0
        ) {
            throw new InvalidArgumentException(
                'La cotización debe ser mayor que cero.'
            );
        }

        if (
            !preg_match(
                '/^[A-Z0-9]{3}$/D',
                (string) $data['MonId'],
            )
        ) {
            throw new InvalidArgumentException(
                'El código de moneda no es válido.'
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
    ): void {
        if (
            filter_var(
                $data[$field],
                FILTER_VALIDATE_INT,
                [
                    'options' => [
                        'min_range' => 1,
                    ],
                ],
            ) === false
        ) {
            throw new InvalidArgumentException(
                "El campo {$field} debe ser un entero positivo."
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
                throw new InvalidArgumentException(
                    "El importe {$field} no es válido."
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

        if (abs($total - $calculated) > 0.00001) {
            throw new InvalidArgumentException(
                'El importe total no coincide con '
                    . 'la suma de los importes parciales.'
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
                throw new InvalidArgumentException(
                    "El campo {$field} es obligatorio "
                        . 'para comprobantes de servicios.'
                );
            }

            $this->validateDate(
                (string) $data[$field],
                $field,
            );
        }

        if (
            $data['FchServDesde']
            > $data['FchServHasta']
        ) {
            throw new InvalidArgumentException(
                'La fecha inicial del servicio no puede '
                    . 'ser posterior a la fecha final.'
            );
        }
    }

    // ==========================================
    // VALIDAR FECHA YYYYMMDD
    // ==========================================

    private function validateDate(
        string $value,
        string $field,
    ): void {
        if (
            !preg_match('/^\d{8}$/D', $value)
            || !checkdate(
                (int) substr($value, 4, 2),
                (int) substr($value, 6, 2),
                (int) substr($value, 0, 4),
            )
        ) {
            throw new InvalidArgumentException(
                "El campo {$field} debe contener "
                    . 'una fecha válida en formato YYYYMMDD.'
            );
        }
    }
}
