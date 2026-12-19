<?php

declare(strict_types=1);

use Webso\Arca\Arca;

require dirname(__DIR__) . '/vendor/autoload.php';

// ==========================================
// CONFIGURACIÓN
// ==========================================

date_default_timezone_set('America/Argentina/Buenos_Aires');

$configPath = dirname(__DIR__) . '/storage/config.php';

if (!is_file($configPath)) {
    exit("No se encontró el archivo de configuración.\n");
}

try {
    $arca = new Arca(require $configPath);

    // ==========================================
    // PROTECCIÓN DEL ENTORNO
    // ==========================================

    if (!$arca->isHomologation()) {
        throw new RuntimeException(
            'Este ejemplo solo puede ejecutarse en homologación.'
        );
    }

    $wsfe = $arca->wsfe();

    // ==========================================
    // DATOS DEL COMPROBANTE
    // ==========================================

    $pointOfSale = 1;

    $voucherType = 11;

    $amount = 1500.00;

    $voucherNumber = $wsfe->getNextVoucherNumber(
        $pointOfSale,
        $voucherType,
    );

    $data = [
        'PtoVta' => $pointOfSale,
        'CbteTipo' => $voucherType,
        'Concepto' => 1,
        'DocTipo' => 99,
        'DocNro' => 0,
        'CbteDesde' => $voucherNumber,
        'CbteHasta' => $voucherNumber,
        'CbteFch' => date('Ymd'),
        'ImpTotal' => $amount,
        'ImpTotConc' => 0,
        'ImpNeto' => $amount,
        'ImpOpEx' => 0,
        'ImpTrib' => 0,
        'ImpIVA' => 0,
        'MonId' => 'PES',
        'MonCotiz' => 1,
        'CondicionIVAReceptorId' => 5,
    ];

    $formattedNumber = sprintf(
        '%05d-%08d',
        $pointOfSale,
        $voucherNumber,
    );

    // ==========================================
    // MOSTRAR SOLICITUD
    // ==========================================

    echo "\n";
    echo "==========================================\n";
    echo " WEBSO ARCA SDK - FACTURA ELECTRÓNICA\n";
    echo "==========================================\n";
    echo "Entorno: HOMOLOGACIÓN\n";
    echo "CUIT: " . $arca->cuit() . "\n";
    echo "Tipo: Factura C\n";
    echo "Comprobante: {$formattedNumber}\n";
    echo "Receptor: Consumidor Final\n";
    echo "Concepto: Productos\n";
    echo "Fecha: " . date('d/m/Y') . "\n";
    echo "Importe: $ " . number_format($amount, 2, ',', '.') . "\n";
    echo "==========================================\n";

    // ==========================================
    // CONFIRMAR EMISIÓN
    // ==========================================

    echo "\n¿Solicitar CAE de homologación? [s/N]: ";

    $confirmation = strtolower(
        trim((string) fgets(STDIN))
    );

    if ($confirmation !== 's') {
        exit("Operación cancelada.\n");
    }

    // ==========================================
    // SOLICITAR CAE
    // ==========================================

    echo "\nSolicitando autorización a ARCA...\n";

    $result = $wsfe->createVoucher($data);

    // ==========================================
    // MOSTRAR RESULTADO
    // ==========================================

    echo "\n";
    echo "==========================================\n";
    echo " RESULTADO DE AUTORIZACIÓN\n";
    echo "==========================================\n";

    if ($result['approved']) {
        echo "Estado: APROBADO\n";
        echo "Comprobante: {$formattedNumber}\n";
        echo "CAE: " . $result['cae'] . "\n";
        echo "Vencimiento CAE: " . $result['cae_expiration'] . "\n";
    } else {
        echo "Estado: RECHAZADO\n";
        echo "Resultado: " . $result['result'] . "\n";
    }

    echo "==========================================\n";

    echo "\nRespuesta completa:\n";

    print_r($result);

    if (!$result['approved']) {
        exit(1);
    }

    // ==========================================
    // CONSULTAR COMPROBANTE AUTORIZADO
    // ==========================================

    echo "\nConsultando comprobante autorizado...\n";

    $voucher = $wsfe->getVoucher(
        $pointOfSale,
        $voucherType,
        $voucherNumber,
    );

    if ($voucher === null) {
        echo "ARCA todavía no devolvió el comprobante.\n";
    } else {
        print_r($voucher);
    }

    echo "\nPrueba finalizada.\n";
} catch (Throwable $e) {
    echo "\nERROR: " . $e->getMessage() . "\n";
    echo "Clase: " . get_class($e) . "\n";
    echo "Archivo: " . $e->getFile() . "\n";
    echo "Línea: " . $e->getLine() . "\n";

    exit(1);
}
