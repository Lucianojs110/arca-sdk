<?php

declare(strict_types=1);

require dirname(__DIR__) . '/vendor/autoload.php';

use Webso\Arca\Arca;
use Webso\Arca\Exceptions\ArcaException;
use Webso\Arca\Exceptions\ValidationException;
use Webso\Arca\Exceptions\AuthenticationException;
use Webso\Arca\Exceptions\CertificateException;

$config = require dirname(__DIR__) . '/storage/config.php';

$arca = new Arca($config);

if (!$arca->isHomologation()) {
    exit("Esta prueba requiere el entorno de homologación.\n");
}

$passed = 0;
$failed = 0;

function testException(
    string $name,
    string $expectedClass,
    int $expectedCode,
    Closure $callback,
): void {
    global $passed, $failed;

    echo "\n{$name}\n";
    echo str_repeat('-', 60) . "\n";

    try {
        $callback();

        echo "[ERROR] No se lanzó ninguna excepción.\n";

        $failed++;
    } catch (ArcaException $exception) {

        if (
            $exception instanceof $expectedClass
            && $exception->getCode() === $expectedCode
        ) {
            echo "[CORRECTO]\n";

            $passed++;
        } else {
            echo "[ERROR] Excepción inesperada.\n";
            echo "Clase esperada: {$expectedClass}\n";
            echo "Código esperado: {$expectedCode}\n";

            $failed++;
        }

        echo 'Clase: ' . $exception::class . "\n";
        echo 'Código: ' . $exception->getCode() . "\n";
        echo 'Mensaje: ' . $exception->getMessage() . "\n";
    } catch (Throwable $exception) {

        echo "[ERROR] Excepción no controlada por el SDK.\n";
        echo 'Clase: ' . $exception::class . "\n";
        echo 'Mensaje: ' . $exception->getMessage() . "\n";

        $failed++;
    }
}

echo "============================================================\n";
echo "WEBSO ARCA SDK - PRUEBAS DE EXCEPCIONES\n";
echo "============================================================\n";

// ==========================================
// CONFIGURACIÓN
// ==========================================

testException(
    '01 - CUIT inválido',
    ValidationException::class,
    ValidationException::INVALID_DOCUMENT,
    function () use ($config) {
        new Arca(array_replace($config, [
            'cuit' => '123',
        ]));
    },
);

testException(
    '02 - Configuración incompleta',
    ValidationException::class,
    ValidationException::REQUIRED_FIELD,
    function () use ($config) {
        $invalid = $config;

        unset($invalid['certificate_path']);

        new Arca($invalid);
    },
);

// ==========================================
// CERTIFICADOS
// ==========================================

testException(
    '03 - Certificado inexistente',
    CertificateException::class,
    CertificateException::CERTIFICATE_NOT_FOUND,
    function () use ($config) {
        $invalid = new Arca(array_replace($config, [
            'certificate_path' =>
            $config['certificate_path'] . '.inexistente',
        ]));

        $invalid->certificates()->fingerprint();
    },
);

testException(
    '04 - Clave privada inexistente',
    CertificateException::class,
    CertificateException::PRIVATE_KEY_NOT_FOUND,
    function () use ($config) {
        $invalid = new Arca(array_replace($config, [
            'private_key_path' =>
            $config['private_key_path'] . '.inexistente',
        ]));

        $invalid->getAccessTicket('wsfe');
    },
);

// ==========================================
// AUTENTICACIÓN
// ==========================================

testException(
    '05 - Servicio WSAA vacío',
    AuthenticationException::class,
    AuthenticationException::INVALID_SERVICE,
    fn() => $arca->getAccessTicket(''),
);

testException(
    '06 - Servicio WSAA inválido',
    AuthenticationException::class,
    AuthenticationException::INVALID_SERVICE,
    fn() => $arca->getAccessTicket('servicio invalido!'),
);

// ==========================================
// CONSULTAS WSFE
// ==========================================

testException(
    '07 - Punto de venta inválido',
    ValidationException::class,
    ValidationException::INVALID_POINT_OF_SALE,
    fn() => $arca->wsfe()->getLastVoucher(0, 11),
);

testException(
    '08 - Tipo de comprobante inválido',
    ValidationException::class,
    ValidationException::INVALID_VOUCHER_TYPE,
    fn() => $arca->wsfe()->getLastVoucher(1, 0),
);

testException(
    '09 - Número de comprobante inválido',
    ValidationException::class,
    ValidationException::INVALID_VOUCHER_NUMBER,
    fn() => $arca->wsfe()->getVoucher(1, 11, 0),
);

testException(
    '10 - Moneda vacía',
    ValidationException::class,
    ValidationException::REQUIRED_FIELD,
    fn() => $arca->wsfe()->getCurrencyQuotation(''),
);

testException(
    '11 - Código de moneda inválido',
    ValidationException::class,
    ValidationException::INVALID_CURRENCY,
    fn() => $arca->wsfe()->getCurrencyQuotation('INVALIDA'),
);

testException(
    '12 - Clase de comprobante vacía',
    ValidationException::class,
    ValidationException::INVALID_VOUCHER_TYPE,
    fn() => $arca->wsfe()->getReceiverVatConditions(''),
);

// ==========================================
// FACTURACIÓN
// ==========================================

testException(
    '13 - Comprobante sin datos',
    ValidationException::class,
    ValidationException::REQUIRED_FIELD,
    fn() => $arca->wsfe()->createVoucher([]),
);

$voucher = [
    'PtoVta' => 1,
    'CbteTipo' => 11,
    'Concepto' => 1,
    'DocTipo' => 99,
    'DocNro' => 0,
    'CondicionIVAReceptorId' => 5,
    'CbteDesde' => 1,
    'CbteHasta' => 1,
    'CbteFch' => date('Ymd'),
    'ImpTotal' => 1500,
    'ImpTotConc' => 0,
    'ImpNeto' => 1500,
    'ImpOpEx' => 0,
    'ImpTrib' => 0,
    'ImpIVA' => 0,
    'MonId' => 'PES',
    'MonCotiz' => 1,
];

testException(
    '14 - Importe negativo',
    ValidationException::class,
    ValidationException::INVALID_AMOUNT,
    fn() => $arca->wsfe()->createVoucher(
        array_replace($voucher, [
            'ImpTotal' => -1500,
        ]),
    ),
);

testException(
    '15 - Diferencia entre total y componentes',
    ValidationException::class,
    ValidationException::INVALID_AMOUNT,
    fn() => $arca->wsfe()->createVoucher(
        array_replace($voucher, [
            'ImpTotal' => 2000,
        ]),
    ),
);

testException(
    '16 - Fecha de comprobante inválida',
    ValidationException::class,
    ValidationException::INVALID_DATE,
    fn() => $arca->wsfe()->createVoucher(
        array_replace($voucher, [
            'CbteFch' => '20260230',
        ]),
    ),
);

testException(
    '17 - Cotización inválida',
    ValidationException::class,
    ValidationException::INVALID_EXCHANGE_RATE,
    fn() => $arca->wsfe()->createVoucher(
        array_replace($voucher, [
            'MonCotiz' => 0,
        ]),
    ),
);

// ==========================================
// QR FISCAL
// ==========================================

testException(
    '18 - QR sin datos fiscales',
    ValidationException::class,
    ValidationException::REQUIRED_FIELD,
    fn() => $arca->wsfe()->getQrUrl([]),
);

$qrVoucher = array_replace($voucher, [
    'Resultado' => 'A',
    'EmisionTipo' => 'CAE',
    'CodAutorizacion' => '12345678901234',
]);

testException(
    '19 - QR de comprobante rechazado',
    ValidationException::class,
    ValidationException::INVALID_QR_DATA,
    fn() => $arca->wsfe()->getQrUrl(
        array_replace($qrVoucher, [
            'Resultado' => 'R',
        ]),
    ),
);

testException(
    '20 - QR con CAE inválido',
    ValidationException::class,
    ValidationException::INVALID_QR_DATA,
    fn() => $arca->wsfe()->getQrUrl(
        array_replace($qrVoucher, [
            'CodAutorizacion' => '123',
        ]),
    ),
);

testException(
    '21 - QR con cotización incorrecta en pesos',
    ValidationException::class,
    ValidationException::INVALID_EXCHANGE_RATE,
    fn() => $arca->wsfe()->getQrUrl(
        array_replace($qrVoucher, [
            'MonCotiz' => 2,
        ]),
    ),
);

// ==========================================
// RESUMEN
// ==========================================

echo "\n";
echo "============================================================\n";
echo "RESUMEN DE PRUEBAS\n";
echo "============================================================\n";

echo 'Total ejecutados: ' . ($passed + $failed) . "\n";
echo "Correctos: {$passed}\n";
echo "Fallidos: {$failed}\n";

if ($failed === 0) {
    echo "\nTODAS LAS PRUEBAS FUERON CORRECTAS.\n";
} else {
    echo "\nEXISTEN PRUEBAS QUE DEBEN REVISARSE.\n";
}

exit($failed === 0 ? 0 : 1);
