<?php

declare(strict_types=1);

use Webso\Arca\Arca;

// ==========================================
// CONFIGURACIÓN GENERAL DE LOS EJEMPLOS
// ==========================================

$pointOfSale = 1;

// ==========================================
// PARÁMETROS BASE
// ==========================================

$base = [
    'PtoVta' => $pointOfSale,
    'Concepto' => 1,

    'DocTipo' => 99,
    'DocNro' => 0,

    'CondicionIVAReceptorId' => 5,

    'ImpTotal' => 0,
    'ImpTotConc' => 0,
    'ImpNeto' => 0,
    'ImpOpEx' => 0,
    'ImpTrib' => 0,
    'ImpIVA' => 0,

    'MonId' => 'PES',
    'MonCotiz' => 1,
];

// ==========================================
// FACTURA C
// ==========================================

$invoiceC = array_replace($base, [
    'CbteTipo' => 11,
    'ImpTotal' => 1500,
    'ImpNeto' => 1500,
]);

// ==========================================
// FACTURA B
// ==========================================

$invoiceB = array_replace($base, [
    'CbteTipo' => 6,

    'ImpTotal' => 12100,
    'ImpNeto' => 10000,
    'ImpIVA' => 2100,

    'Iva' => [
        'AlicIva' => [
            [
                'Id' => 5,
                'BaseImp' => 10000,
                'Importe' => 2100,
            ],
        ],
    ],
]);

// ==========================================
// GENERADOR DE NOTAS DE CRÉDITO Y DÉBITO
// ==========================================

$createNote = static function (
    Arca $arca,
    int $invoiceType,
    int $noteType,
    int $pointOfSale,
    float $percentage = 100
): array {

    echo PHP_EOL;
    echo "Número de factura asociada: ";

    $invoiceNumber = filter_var(
        trim((string) fgets(STDIN)),
        FILTER_VALIDATE_INT,
        ['options' => ['min_range' => 1]]
    );

    if ($invoiceNumber === false) {
        throw new RuntimeException(
            'Número de factura inválido.'
        );
    }

    $original = $arca->wsfe()->getVoucher(
        $pointOfSale,
        $invoiceType,
        $invoiceNumber
    );

    if ($original === null) {
        throw new RuntimeException(
            'No se encontró la factura asociada.'
        );
    }

    $factor = $percentage / 100;

    $data = [
        'PtoVta' => $pointOfSale,
        'CbteTipo' => $noteType,

        'Concepto' => (int) $original['Concepto'],

        'DocTipo' => (int) $original['DocTipo'],
        'DocNro' => $original['DocNro'],

        'CondicionIVAReceptorId' =>
        (int) $original['CondicionIVAReceptorId'],

        'ImpTotal' => 0,

        'ImpTotConc' => round(
            (float) $original['ImpTotConc'] * $factor,
            2
        ),

        'ImpNeto' => round(
            (float) $original['ImpNeto'] * $factor,
            2
        ),

        'ImpOpEx' => round(
            (float) $original['ImpOpEx'] * $factor,
            2
        ),

        'ImpTrib' => round(
            (float) $original['ImpTrib'] * $factor,
            2
        ),

        'ImpIVA' => round(
            (float) $original['ImpIVA'] * $factor,
            2
        ),

        'MonId' => $original['MonId'],
        'MonCotiz' => $original['MonCotiz'],

        'CbtesAsoc' => [
            'CbteAsoc' => [
                [
                    'Tipo' => $invoiceType,
                    'PtoVta' => $pointOfSale,
                    'Nro' => $invoiceNumber,
                    'Cuit' => $arca->cuit(),
                    'CbteFch' => $original['CbteFch'],
                ],
            ],
        ],
    ];

    // ==========================================
    // ALÍCUOTAS DE IVA
    // ==========================================

    if (!empty($original['Iva']['AlicIva'])) {

        $items = $original['Iva']['AlicIva'];

        if (isset($items['Id'])) {
            $items = [$items];
        }

        $vat = [];

        foreach ($items as $item) {

            $vat[] = [
                'Id' => (int) $item['Id'],

                'BaseImp' => round(
                    (float) $item['BaseImp'] * $factor,
                    2
                ),

                'Importe' => round(
                    (float) $item['Importe'] * $factor,
                    2
                ),
            ];
        }

        $data['Iva'] = [
            'AlicIva' => $vat,
        ];

        $data['ImpIVA'] = round(
            array_sum(array_column($vat, 'Importe')),
            2
        );

        $data['ImpNeto'] = round(
            array_sum(array_column($vat, 'BaseImp')),
            2
        );
    }

    // ==========================================
    // OTROS TRIBUTOS
    // ==========================================

    if (!empty($original['Tributos']['Tributo'])) {

        $items = $original['Tributos']['Tributo'];

        if (isset($items['Id'])) {
            $items = [$items];
        }

        $taxes = [];

        foreach ($items as $item) {

            $item['BaseImp'] = round(
                (float) $item['BaseImp'] * $factor,
                2
            );

            $item['Importe'] = round(
                (float) $item['Importe'] * $factor,
                2
            );

            $taxes[] = $item;
        }

        $data['Tributos'] = [
            'Tributo' => $taxes,
        ];

        $data['ImpTrib'] = round(
            array_sum(array_column($taxes, 'Importe')),
            2
        );
    }

    // ==========================================
    // FECHAS DE SERVICIOS
    // ==========================================

    if (in_array($data['Concepto'], [2, 3], true)) {

        $data['FchServDesde'] =
            $original['FchServDesde'];

        $data['FchServHasta'] =
            $original['FchServHasta'];

        $data['FchVtoPago'] = max(
            date('Ymd'),
            (string) $original['FchVtoPago']
        );
    }

    // ==========================================
    // MONEDA EXTRANJERA
    // ==========================================

    if (!empty($original['CanMisMonExt'])) {
        $data['CanMisMonExt'] =
            $original['CanMisMonExt'];
    }

    // ==========================================
    // TOTAL DEL COMPROBANTE
    // ==========================================

    $data['ImpTotal'] = round(
        $data['ImpTotConc'] +
            $data['ImpNeto'] +
            $data['ImpOpEx'] +
            $data['ImpTrib'] +
            $data['ImpIVA'],
        2
    );

    return $data;
};

// ==========================================
// CATÁLOGO DE COMPROBANTES
// ==========================================

return [

    // ======================================
    // 01. FACTURA A
    // ======================================

    'invoice-a' => static function (
        Arca $arca
    ) use ($invoiceB): array {

        echo "CUIT del receptor responsable inscripto: ";

        $cuit = trim((string) fgets(STDIN));

        if (!preg_match('/^\d{11}$/', $cuit)) {
            throw new RuntimeException(
                'CUIT inválido.'
            );
        }

        return array_replace($invoiceB, [
            'CbteTipo' => 1,

            'DocTipo' => 80,
            'DocNro' => $cuit,

            'CondicionIVAReceptorId' => 1,
        ]);
    },

    // ======================================
    // 02. FACTURA B
    // ======================================

    'invoice-b' => $invoiceB,

    // ======================================
    // 03. FACTURA C
    // ======================================

    'invoice-c' => $invoiceC,

    // ======================================
    // 04. NOTA DE CRÉDITO A
    // ======================================

    'credit-note-a' => static fn(Arca $arca): array =>
    $createNote(
        $arca,
        invoiceType: 1,
        noteType: 3,
        pointOfSale: $pointOfSale,
        percentage: 100
    ),

    // ======================================
    // 05. NOTA DE CRÉDITO B
    // ======================================

    'credit-note-b' => static fn(Arca $arca): array =>
    $createNote(
        $arca,
        invoiceType: 6,
        noteType: 8,
        pointOfSale: $pointOfSale,
        percentage: 100
    ),

    // ======================================
    // 06. NOTA DE CRÉDITO C
    // ======================================

    'credit-note-c' => static fn(Arca $arca): array =>
    $createNote(
        $arca,
        invoiceType: 11,
        noteType: 13,
        pointOfSale: $pointOfSale,
        percentage: 100
    ),

    // ======================================
    // 07. NOTA DE DÉBITO A
    // ======================================

    'debit-note-a' => static fn(Arca $arca): array =>
    $createNote(
        $arca,
        invoiceType: 1,
        noteType: 2,
        pointOfSale: $pointOfSale,
        percentage: 25
    ),

    // ======================================
    // 08. NOTA DE DÉBITO B
    // ======================================

    'debit-note-b' => static fn(Arca $arca): array =>
    $createNote(
        $arca,
        invoiceType: 6,
        noteType: 7,
        pointOfSale: $pointOfSale,
        percentage: 25
    ),

    // ======================================
    // 09. NOTA DE DÉBITO C
    // ======================================

    'debit-note-c' => static fn(Arca $arca): array =>
    $createNote(
        $arca,
        invoiceType: 11,
        noteType: 12,
        pointOfSale: $pointOfSale,
        percentage: 25
    ),

    // ======================================
    // 10. FACTURA DE SERVICIOS
    // ======================================

    'invoice-services' => static function (
        Arca $arca
    ) use ($invoiceC): array {

        $today = new DateTimeImmutable('today');

        return array_replace($invoiceC, [
            'Concepto' => 2,

            'ImpTotal' => 25000,
            'ImpNeto' => 25000,

            'FchServDesde' => $today
                ->modify('first day of this month')
                ->format('Ymd'),

            'FchServHasta' => $today
                ->modify('last day of this month')
                ->format('Ymd'),

            'FchVtoPago' => $today
                ->modify('last day of this month')
                ->format('Ymd'),
        ]);
    },

    // ======================================
    // 11. PRODUCTOS Y SERVICIOS
    // ======================================

    'invoice-mixed' => static function (
        Arca $arca
    ) use ($invoiceC): array {

        $today = new DateTimeImmutable('today');

        return array_replace($invoiceC, [
            'Concepto' => 3,

            'ImpTotal' => 35000,
            'ImpNeto' => 35000,

            'FchServDesde' => $today
                ->format('Ymd'),

            'FchServHasta' => $today
                ->format('Ymd'),

            'FchVtoPago' => $today
                ->modify('+10 days')
                ->format('Ymd'),
        ]);
    },

    // ======================================
    // 12. FACTURA EN DÓLARES
    // ======================================

    'invoice-usd' => static function (
        Arca $arca
    ) use ($invoiceC): array {

        $quotation = $arca
            ->wsfe()
            ->getCurrencyQuotation('DOL');

        $exchangeRate = (float) (
            $quotation['MonCotiz'] ?? 0
        );

        if ($exchangeRate <= 0) {
            throw new RuntimeException(
                'No se obtuvo una cotización válida.'
            );
        }

        return array_replace($invoiceC, [
            'ImpTotal' => 100,
            'ImpNeto' => 100,

            'MonId' => 'DOL',
            'MonCotiz' => $exchangeRate,

            'CanMisMonExt' => 'N',
        ]);
    },

    // ======================================
    // 13. MÚLTIPLES ALÍCUOTAS DE IVA
    // ======================================

    'invoice-multiple-vat' => array_replace(
        $invoiceB,
        [
            'ImpTotal' => 20165,
            'ImpNeto' => 17000,
            'ImpIVA' => 3165,

            'Iva' => [
                'AlicIva' => [

                    // IVA 21%.
                    [
                        'Id' => 5,
                        'BaseImp' => 10000,
                        'Importe' => 2100,
                    ],

                    // IVA 10,5%.
                    [
                        'Id' => 4,
                        'BaseImp' => 5000,
                        'Importe' => 525,
                    ],

                    // IVA 27%.
                    [
                        'Id' => 6,
                        'BaseImp' => 2000,
                        'Importe' => 540,
                    ],
                ],
            ],
        ]
    ),

    // ======================================
    // 14. OPERACIONES EXENTAS Y NO GRAVADAS
    // ======================================

    'invoice-exempt' => array_replace(
        $invoiceB,
        [
            'ImpTotal' => 15100,
            'ImpTotConc' => 1000,
            'ImpOpEx' => 2000,
        ]
    ),

    // ======================================
    // 15. OTROS TRIBUTOS
    // ======================================

    'invoice-taxes' => array_replace(
        $invoiceB,
        [
            'ImpTotal' => 12300,
            'ImpTrib' => 200,

            'Tributos' => [
                'Tributo' => [
                    [
                        'Id' => 3,
                        'Desc' => 'Tributo municipal de prueba',
                        'BaseImp' => 10000,
                        'Alic' => 2,
                        'Importe' => 200,
                    ],
                ],
            ],
        ]
    ),

    // ======================================
    // 16. FACTURA CON IVA 0%
    // ======================================

    'invoice-zero-vat' => array_replace(
        $invoiceB,
        [
            'ImpTotal' => 10000,
            'ImpNeto' => 10000,
            'ImpIVA' => 0,

            'Iva' => [
                'AlicIva' => [
                    [
                        'Id' => 3,
                        'BaseImp' => 10000,
                        'Importe' => 0,
                    ],
                ],
            ],
        ]
    ),

    // ======================================
    // 17. NOTA DE CRÉDITO PARCIAL
    // ======================================

    'credit-note-partial' => static fn(Arca $arca): array =>
    $createNote(
        $arca,
        invoiceType: 11,
        noteType: 13,
        pointOfSale: $pointOfSale,
        percentage: 50
    ),
];
