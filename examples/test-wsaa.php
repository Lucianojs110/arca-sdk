<?php

declare(strict_types=1);

require_once __DIR__ . '/../vendor/autoload.php';

use Webso\Arca\Arca;

echo "==========================================\n";
echo "WEBSO ARCA SDK - PRUEBA WSAA\n";
echo "==========================================\n\n";

try {

    // ==========================================
    // CARGAR CONFIGURACIÓN PRIVADA
    // ==========================================

    $configPath = dirname(__DIR__) . '/storage/config.php';

    if (!is_file($configPath)) {
        throw new RuntimeException(
            'No se encontró el archivo storage/config.php.'
        );
    }

    $config = require $configPath;

    // ==========================================
    // INICIALIZAR SDK
    // ==========================================

    $arca = new Arca($config);

    $service = 'wsfe';

    echo "CUIT: {$arca->cuit()}\n";
    echo "Entorno: {$arca->environment()}\n";
    echo "Servicio: {$service}\n\n";

    // ==========================================
    // SOLICITAR TICKET DE ACCESO
    // ==========================================

    echo "Solicitando ticket de acceso...\n\n";

    $ticket = $arca->getAccessTicket($service);

    // ==========================================
    // RESULTADO
    // ==========================================

    echo "AUTENTICACION EXITOSA\n\n";

    echo "Token: " . strlen($ticket->token()) . " caracteres\n";
    echo "Sign: " . strlen($ticket->sign()) . " caracteres\n";

    echo "Generado: "
        . $ticket->generationTime->format('Y-m-d H:i:s P')
        . "\n";

    echo "Vencimiento: "
        . $ticket->expirationTime->format('Y-m-d H:i:s P')
        . "\n";

    echo "Ticket vigente: "
        . ($ticket->isValid() ? 'SI' : 'NO')
        . "\n";
} catch (Throwable $e) {

    echo "\nERROR DE AUTENTICACION\n\n";

    echo "Tipo: " . get_class($e) . "\n";
    echo "Mensaje: " . $e->getMessage() . "\n";

    // Mostrar la causa original del error.
    $previous = $e->getPrevious();

    while ($previous !== null) {

        echo "\nCausa: " . get_class($previous) . "\n";
        echo "Detalle: " . $previous->getMessage() . "\n";

        $previous = $previous->getPrevious();
    }

    exit(1);
}
