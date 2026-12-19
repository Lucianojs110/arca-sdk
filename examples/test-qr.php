<?php

declare(strict_types=1);

require dirname(__DIR__) . '/vendor/autoload.php';

use Webso\Arca\Arca;

try {
    // ==========================================
    // CONFIGURACIÓN
    // ==========================================

    $configPath = dirname(__DIR__) . '/storage/config.php';

    if (!is_file($configPath)) {
        throw new RuntimeException(
            'No se encontró el archivo storage/config.php.'
        );
    }

    $arca = new Arca(require $configPath);

    if (!$arca->isHomologation()) {
        throw new RuntimeException(
            'Esta prueba debe ejecutarse en homologación.'
        );
    }

    $wsfe = $arca->wsfe();

    // ==========================================
    // DATOS DEL COMPROBANTE
    // ==========================================

    echo PHP_EOL;
    echo "============================================================\n";
    echo "GENERACIÓN DE QR FISCAL - ARCA SDK\n";
    echo "============================================================\n";
    echo PHP_EOL;

    $pointOfSale = filter_var(
        readline('Punto de venta [1]: ') ?: '1',
        FILTER_VALIDATE_INT
    );

    $voucherType = filter_var(
        readline('Tipo de comprobante [7]: ') ?: '7',
        FILTER_VALIDATE_INT
    );

    $voucherNumber = filter_var(
        readline('Número de comprobante [1]: ') ?: '1',
        FILTER_VALIDATE_INT
    );

    if (
        $pointOfSale === false
        || $voucherType === false
        || $voucherNumber === false
        || $pointOfSale <= 0
        || $voucherType <= 0
        || $voucherNumber <= 0
    ) {
        throw new InvalidArgumentException(
            'Los datos del comprobante son inválidos.'
        );
    }

    // ==========================================
    // CONSULTAR COMPROBANTE
    // ==========================================

    echo PHP_EOL;
    echo "Consultando comprobante en ARCA...\n";

    $voucher = $wsfe->getVoucher(
        $pointOfSale,
        $voucherType,
        $voucherNumber,
    );

    if ($voucher === null) {
        throw new RuntimeException(
            'No se encontró el comprobante solicitado.'
        );
    }

    // ==========================================
    // GENERAR DATOS DEL QR
    // ==========================================

    $data = $wsfe->getQrData($voucher);

    $json = $wsfe->getQrJson($voucher);

    $base64 = $wsfe->getQrBase64($voucher);

    $url = $wsfe->getQrUrl($voucher);

    echo PHP_EOL;
    echo "============================================================\n";
    echo "DATOS FISCALES DEL QR\n";
    echo "============================================================\n";

    print_r($data);

    // ==========================================
    // MOSTRAR JSON
    // ==========================================

    echo PHP_EOL;
    echo "============================================================\n";
    echo "JSON\n";
    echo "============================================================\n";

    echo json_encode(
        $data,
        JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR
    ) . PHP_EOL;

    // ==========================================
    // MOSTRAR BASE64
    // ==========================================

    echo PHP_EOL;
    echo "============================================================\n";
    echo "BASE64\n";
    echo "============================================================\n";

    echo $base64 . PHP_EOL;

    // ==========================================
    // MOSTRAR URL
    // ==========================================

    echo PHP_EOL;
    echo "============================================================\n";
    echo "URL DEL QR FISCAL\n";
    echo "============================================================\n";

    echo $url . PHP_EOL;

    // ==========================================
    // VERIFICAR URL GENERADA
    // ==========================================

    $query = parse_url($url, PHP_URL_QUERY);

    if (!is_string($query)) {
        throw new RuntimeException(
            'La URL no contiene parámetros.'
        );
    }

    parse_str($query, $parameters);

    if (
        !isset($parameters['p'])
        || !is_string($parameters['p'])
    ) {
        throw new RuntimeException(
            'No se encontró el parámetro p.'
        );
    }

    if ($parameters['p'] !== $base64) {
        throw new RuntimeException(
            'El Base64 de la URL no coincide.'
        );
    }

    $decoded = base64_decode(
        $parameters['p'],
        true
    );

    if ($decoded === false || $decoded !== $json) {
        throw new RuntimeException(
            'No se pudo verificar el JSON codificado.'
        );
    }

    $decodedData = json_decode(
        $decoded,
        true,
        512,
        JSON_THROW_ON_ERROR
    );

    if ($decodedData !== $data) {
        throw new RuntimeException(
            'Los datos decodificados no coinciden.'
        );
    }

    // ==========================================
    // VERIFICAR DATOS FISCALES
    // ==========================================

    if (
        (string) $decodedData['codAut']
        !== (string) $voucher['CodAutorizacion']
    ) {
        throw new RuntimeException(
            'El CAE del QR no coincide con el comprobante.'
        );
    }

    if (
        abs(
            (float) $decodedData['importe']
                - (float) $voucher['ImpTotal']
        ) > 0.001
    ) {
        throw new RuntimeException(
            'El importe del QR no coincide.'
        );
    }

    if (
        $decodedData['moneda']
        !== $voucher['MonId']
    ) {
        throw new RuntimeException(
            'La moneda del QR no coincide.'
        );
    }

    // ==========================================
    // RESULTADO
    // ==========================================

    echo PHP_EOL;
    echo "============================================================\n";
    echo "RESULTADO DE LA PRUEBA\n";
    echo "============================================================\n";

    echo "[OK] Comprobante consultado.\n";
    echo "[OK] Datos fiscales generados.\n";
    echo "[OK] JSON generado.\n";
    echo "[OK] Base64 generado.\n";
    echo "[OK] URL generada.\n";
    echo "[OK] Decodificación verificada.\n";
    echo "[OK] CAE verificado.\n";
    echo "[OK] Importe verificado.\n";
    echo "[OK] Moneda verificada.\n";

    echo PHP_EOL;
    echo "PRUEBA COMPLETADA CORRECTAMENTE.\n";
    echo PHP_EOL;

    exit(0);
} catch (Throwable $e) {
    echo PHP_EOL;
    echo "ERROR: " . $e->getMessage() . PHP_EOL;
    echo "Clase: " . get_class($e) . PHP_EOL;

    exit(1);
}
