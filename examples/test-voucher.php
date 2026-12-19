<?php

declare(strict_types=1);

require dirname(__DIR__) . '/vendor/autoload.php';

use Webso\Arca\Arca;

date_default_timezone_set('America/Argentina/Buenos_Aires');

// ==========================================
// NOMBRES DE LOS ESCENARIOS
// ==========================================

$labels = [
    'invoice-a' => 'Factura A',
    'invoice-b' => 'Factura B',
    'invoice-c' => 'Factura C',

    'credit-note-a' => 'Nota de Crédito A',
    'credit-note-b' => 'Nota de Crédito B',
    'credit-note-c' => 'Nota de Crédito C',

    'debit-note-a' => 'Nota de Débito A',
    'debit-note-b' => 'Nota de Débito B',
    'debit-note-c' => 'Nota de Débito C',

    'invoice-services' => 'Factura de servicios',
    'invoice-mixed' => 'Factura de productos y servicios',
    'invoice-usd' => 'Factura en dólares',
    'invoice-multiple-vat' => 'Factura con múltiples IVA',
    'invoice-exempt' => 'Factura con exentos y no gravados',
    'invoice-taxes' => 'Factura con otros tributos',
    'invoice-zero-vat' => 'Factura con IVA 0%',
    'credit-note-partial' => 'Nota de Crédito parcial',
];

// ==========================================
// MOSTRAR ENCABEZADO
// ==========================================

function showTitle(string $title): void
{
    echo PHP_EOL;
    echo str_repeat('=', 60) . PHP_EOL;
    echo $title . PHP_EOL;
    echo str_repeat('=', 60) . PHP_EOL;
}

// ==========================================
// EJECUTAR UN ESCENARIO
// ==========================================

function executeVoucher(
    Arca $arca,
    string $name,
    array|Closure $example,
    string $label
): array {

    $wsfe = $arca->wsfe();

    showTitle($label);

    // Resolver parámetros estáticos o dinámicos.

    $data = $example instanceof Closure
        ? $example($arca)
        : $example;

    if (!is_array($data)) {
        throw new RuntimeException(
            'El escenario debe devolver un array.'
        );
    }

    if (!isset($data['PtoVta'], $data['CbteTipo'])) {
        throw new RuntimeException(
            'Faltan PtoVta o CbteTipo.'
        );
    }

    $pointOfSale = (int) $data['PtoVta'];
    $voucherType = (int) $data['CbteTipo'];

    // ======================================
    // NUMERACIÓN Y FECHA
    // ======================================

    $number = $wsfe->getNextVoucherNumber(
        $pointOfSale,
        $voucherType
    );

    $data['CbteDesde'] = $number;
    $data['CbteHasta'] = $number;
    $data['CbteFch'] ??= date('Ymd');

    $formattedNumber = sprintf(
        '%05d-%08d',
        $pointOfSale,
        $number
    );

    // ======================================
    // MOSTRAR PARÁMETROS
    // ======================================

    echo PHP_EOL;
    echo "Escenario: {$name}" . PHP_EOL;
    echo "Comprobante: {$formattedNumber}" . PHP_EOL;
    echo "Tipo: {$voucherType}" . PHP_EOL;
    echo "Fecha: {$data['CbteFch']}" . PHP_EOL;
    echo "Moneda: {$data['MonId']}" . PHP_EOL;
    echo "Importe: {$data['ImpTotal']}" . PHP_EOL;

    showTitle('PARÁMETROS');

    print_r($data);

    // ======================================
    // CONFIRMAR AUTORIZACIÓN
    // ======================================

    echo PHP_EOL;
    echo "¿Solicitar CAE de homologación? [s/N]: ";

    $confirmation = strtolower(
        trim((string) fgets(STDIN))
    );

    if ($confirmation !== 's') {

        echo "Operación omitida." . PHP_EOL;

        return [
            'scenario' => $name,
            'status' => 'skipped',
            'voucher' => $formattedNumber,
            'cae' => null,
            'message' => 'Cancelado por el usuario.',
        ];
    }

    // ======================================
    // SOLICITAR CAE
    // ======================================

    echo PHP_EOL;
    echo "Solicitando autorización a ARCA..." . PHP_EOL;

    try {

        $result = $wsfe->createVoucher($data);
    } catch (Throwable $e) {

        return [
            'scenario' => $name,
            'status' => 'uncertain',
            'voucher' => $formattedNumber,
            'cae' => null,
            'message' => $e->getMessage(),
            'point_of_sale' => $pointOfSale,
            'voucher_type' => $voucherType,
            'voucher_number' => $number,
        ];
    }

    showTitle('RESULTADO ARCA');

    print_r($result);

    // ======================================
    // COMPROBANTE RECHAZADO
    // ======================================

    if (!$result['approved']) {

        return [
            'scenario' => $name,
            'status' => 'rejected',
            'voucher' => $formattedNumber,
            'cae' => null,
            'message' => 'Comprobante rechazado por ARCA.',
        ];
    }

    // ======================================
    // CONSULTAR COMPROBANTE AUTORIZADO
    // ======================================

    try {

        $voucher = $wsfe->getVoucher(
            $pointOfSale,
            $voucherType,
            $number
        );

        showTitle('CONSULTA DEL COMPROBANTE');

        print_r($voucher);

        if ($voucher === null) {
            throw new RuntimeException(
                'No se encontró el comprobante autorizado.'
            );
        }

        if (
            (string) ($voucher['CodAutorizacion'] ?? '') !==
            (string) $result['cae']
        ) {
            throw new RuntimeException(
                'El CAE consultado no coincide.'
            );
        }

        if (
            (int) ($voucher['PtoVta'] ?? 0) !== $pointOfSale ||
            (int) ($voucher['CbteTipo'] ?? 0) !== $voucherType ||
            (int) ($voucher['CbteDesde'] ?? 0) !== $number ||
            (int) ($voucher['CbteHasta'] ?? 0) !== $number
        ) {
            throw new RuntimeException(
                'La identificación del comprobante no coincide.'
            );
        }

        // ==================================
        // VERIFICAR IMPORTE Y MONEDA
        // ==================================

        if (
            !isset($voucher['ImpTotal']) ||
            abs(
                (float) $voucher['ImpTotal'] -
                    (float) $data['ImpTotal']
            ) > 0.001
        ) {
            throw new RuntimeException(
                'El importe consultado no coincide.'
            );
        }

        if (
            (string) ($voucher['MonId'] ?? '') !==
            (string) $data['MonId']
        ) {
            throw new RuntimeException(
                'La moneda consultada no coincide.'
            );
        }

        // ==================================
        // VERIFICAR COMPROBANTES ASOCIADOS
        // ==================================

        if (!empty($data['CbtesAsoc']['CbteAsoc'])) {

            $expected = $data['CbtesAsoc']['CbteAsoc'];

            $received =
                $voucher['CbtesAsoc']['CbteAsoc'] ?? [];

            if (isset($expected['Tipo'])) {
                $expected = [$expected];
            }

            if (isset($received['Tipo'])) {
                $received = [$received];
            }

            foreach ($expected as $association) {

                $found = false;

                foreach ($received as $item) {

                    if (
                        (int) ($item['Tipo'] ?? 0) ===
                        (int) $association['Tipo'] &&

                        (int) ($item['PtoVta'] ?? 0) ===
                        (int) $association['PtoVta'] &&

                        (int) ($item['Nro'] ?? 0) ===
                        (int) $association['Nro']
                    ) {
                        $found = true;
                        break;
                    }
                }

                if (!$found) {
                    throw new RuntimeException(
                        'No se pudo verificar un comprobante asociado.'
                    );
                }
            }

            echo "Comprobantes asociados verificados." . PHP_EOL;
        }
    } catch (Throwable $e) {

        return [
            'scenario' => $name,
            'status' => 'unverified',
            'voucher' => $formattedNumber,
            'cae' => $result['cae'],
            'message' => $e->getMessage(),
            'point_of_sale' => $pointOfSale,
            'voucher_type' => $voucherType,
            'voucher_number' => $number,
        ];
    }

    // ======================================
    // RESULTADO CORRECTO
    // ======================================

    showTitle('COMPROBANTE AUTORIZADO');

    echo "Comprobante: {$formattedNumber}" . PHP_EOL;
    echo "CAE: {$result['cae']}" . PHP_EOL;
    echo "Vencimiento: {$result['cae_expiration']}" . PHP_EOL;

    echo "Observaciones: " .
        count($result['observations'] ?? []) . PHP_EOL;

    echo PHP_EOL;
    echo "CAE verificado correctamente." . PHP_EOL;
    echo "Importe y moneda verificados." . PHP_EOL;
    echo "PRUEBA COMPLETADA CORRECTAMENTE." . PHP_EOL;

    return [
        'scenario' => $name,
        'status' => 'approved',
        'voucher' => $formattedNumber,
        'cae' => $result['cae'],
        'message' => 'Autorizado y verificado.',
    ];
}

// ==========================================
// MOSTRAR RESUMEN DE EJECUCIÓN
// ==========================================

function showSummary(
    array $results,
    array $labels
): void {

    showTitle('RESUMEN DE PRUEBAS');

    $statuses = [
        'approved' => 'CORRECTO',
        'rejected' => 'RECHAZADO',
        'skipped' => 'OMITIDO',
        'error' => 'ERROR',
        'uncertain' => 'ESTADO INCIERTO',
        'unverified' => 'SIN VERIFICAR',
    ];

    $counts = array_fill_keys(
        array_keys($statuses),
        0
    );

    foreach ($results as $result) {

        $status = $result['status'];

        $counts[$status]++;

        $label = $labels[$result['scenario']]
            ?? $result['scenario'];

        echo sprintf(
            "[%s] %s\n",
            $statuses[$status],
            $label
        );

        if (!empty($result['voucher'])) {
            echo "    Comprobante: {$result['voucher']}" . PHP_EOL;
        }

        if (!empty($result['cae'])) {
            echo "    CAE: {$result['cae']}" . PHP_EOL;
        }

        echo "    {$result['message']}" . PHP_EOL;

        if (
            in_array(
                $status,
                ['uncertain', 'unverified'],
                true
            )
        ) {

            echo sprintf(
                "    Consultar: tipo %d, punto %d, número %d\n",
                $result['voucher_type'],
                $result['point_of_sale'],
                $result['voucher_number']
            );

            echo "    No reintentar sin verificar." . PHP_EOL;
        }

        echo PHP_EOL;
    }

    echo str_repeat('-', 60) . PHP_EOL;

    echo "Total ejecutados: " . count($results) . PHP_EOL;
    echo "Correctos: {$counts['approved']}" . PHP_EOL;
    echo "Rechazados: {$counts['rejected']}" . PHP_EOL;
    echo "Omitidos: {$counts['skipped']}" . PHP_EOL;
    echo "Errores: {$counts['error']}" . PHP_EOL;
    echo "Estados inciertos: {$counts['uncertain']}" . PHP_EOL;
    echo "Sin verificar: {$counts['unverified']}" . PHP_EOL;
}

// ==========================================
// INICIO DEL EJECUTADOR
// ==========================================

try {

    $configPath = dirname(__DIR__) . '/storage/config.php';

    if (!is_file($configPath)) {
        throw new RuntimeException(
            'No se encontró storage/config.php.'
        );
    }

    $config = require $configPath;

    $arca = new Arca($config);

    if (!$arca->isHomologation()) {
        throw new RuntimeException(
            'Este ejecutador solo permite operar en homologación.'
        );
    }

    // ======================================
    // CARGAR CATÁLOGO
    // ======================================

    $catalogPath = __DIR__ . '/vouchers.php';

    if (!is_file($catalogPath)) {
        throw new RuntimeException(
            'No se encontró examples/vouchers.php.'
        );
    }

    $examples = require $catalogPath;

    if (!is_array($examples) || $examples === []) {
        throw new RuntimeException(
            'El catálogo de comprobantes está vacío.'
        );
    }

    $names = array_keys($examples);

    $selected = $argv[1] ?? null;

    // ======================================
    // MENÚ INTERACTIVO
    // ======================================

    if ($selected === null) {

        showTitle('ARCA SDK - PRUEBAS DE COMPROBANTES');

        echo "Ambiente: homologación" . PHP_EOL;
        echo "CUIT: " . $arca->cuit() . PHP_EOL;
        echo PHP_EOL;

        foreach ($names as $index => $name) {

            echo sprintf(
                "%2d. %s\n",
                $index + 1,
                $labels[$name] ?? $name
            );
        }

        echo PHP_EOL;
        echo " T. Ejecutar todos los escenarios" . PHP_EOL;
        echo " 0. Salir" . PHP_EOL;
        echo PHP_EOL;

        echo "Seleccionar opción: ";

        $option = strtolower(
            trim((string) fgets(STDIN))
        );

        if ($option === '0') {
            exit(0);
        }

        if ($option === 't') {

            $selected = 'all';
        } elseif (ctype_digit($option)) {

            $index = (int) $option - 1;

            if (!isset($names[$index])) {
                throw new RuntimeException(
                    'Opción inválida.'
                );
            }

            $selected = $names[$index];
        } else {

            throw new RuntimeException(
                'Opción inválida.'
            );
        }
    }

    // ======================================
    // SELECCIONAR ESCENARIOS
    // ======================================

    if ($selected === 'all') {

        $queue = $names;
    } else {

        if (!isset($examples[$selected])) {
            throw new RuntimeException(
                "El escenario '{$selected}' no existe."
            );
        }

        $queue = [$selected];
    }

    // ======================================
    // EJECUTAR PRUEBAS
    // ======================================

    $results = [];

    foreach ($queue as $name) {

        try {

            $result = executeVoucher(
                $arca,
                $name,
                $examples[$name],
                $labels[$name] ?? $name
            );
        } catch (Throwable $e) {

            $result = [
                'scenario' => $name,
                'status' => 'error',
                'voucher' => null,
                'cae' => null,
                'message' => $e->getMessage(),
            ];

            echo PHP_EOL;
            echo "ERROR: {$e->getMessage()}" . PHP_EOL;
        }

        $results[] = $result;

        // Detener ante una autorización incierta
        // o un comprobante que no pudo verificarse.

        if (
            in_array(
                $result['status'],
                ['uncertain', 'unverified'],
                true
            )
        ) {

            echo PHP_EOL;
            echo "Ejecución detenida por seguridad." . PHP_EOL;
            echo "Verificar el comprobante antes de continuar." . PHP_EOL;

            break;
        }
    }

    // ======================================
    // RESUMEN FINAL
    // ======================================

    showSummary($results, $labels);

    $hasErrors = false;

    foreach ($results as $result) {

        if (
            !in_array(
                $result['status'],
                ['approved', 'skipped'],
                true
            )
        ) {
            $hasErrors = true;
            break;
        }
    }

    exit($hasErrors ? 1 : 0);
} catch (Throwable $e) {

    showTitle('ERROR GENERAL');

    echo "Mensaje: {$e->getMessage()}" . PHP_EOL;
    echo "Clase: " . get_class($e) . PHP_EOL;

    exit(1);
}
