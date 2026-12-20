<?php

declare(strict_types=1);

use Webso\Arca\Arca;
use Webso\Arca\Exceptions\ArcaException;
use Webso\Arca\Exceptions\WebServiceException;

require dirname(__DIR__) . '/vendor/autoload.php';

$configPath = dirname(__DIR__) . '/storage/config.php';

if (!is_file($configPath)) {
    exit("No se encontró storage/config.php.\n");
}

try {
    $config = require $configPath;

    $arca = new Arca($config);

    if (!$arca->isHomologation()) {
        exit("Esta prueba solo permite homologación.\n");
    }

    echo "\n==========================================\n";
    echo " ARCA SDK - PRUEBA DE PADRÓN\n";
    echo "==========================================\n\n";

    echo "Entorno: {$arca->environment()}\n";
    echo "CUIT representado: {$arca->cuit()}\n\n";

    $padron = $arca->padron();

    // ==========================================
    // ESTADO DE LOS SERVIDORES
    // ==========================================

    echo "Comprobando servidores...\n\n";

    $status = $padron->dummy();

    print_r($status);

    if (
        $status['app_server'] !== 'OK'
        || $status['db_server'] !== 'OK'
        || $status['auth_server'] !== 'OK'
    ) {
        exit("\nEl servicio no está disponible.\n");
    }

    // ==========================================
    // AUTENTICACIÓN
    // ==========================================

    echo "\nObteniendo ticket de acceso...\n";

    $ticket = $arca->getAccessTicket(
        'ws_sr_constancia_inscripcion',
    );

    echo "Ticket obtenido correctamente.\n";

    echo "Generación: "
        . $ticket->generationTime->format('Y-m-d H:i:s P')
        . "\n";

    echo "Vencimiento: "
        . $ticket->expirationTime->format('Y-m-d H:i:s P')
        . "\n";

    echo "Vigente: "
        . ($ticket->isValid() ? 'SI' : 'NO')
        . "\n";

    // ==========================================
    // CONSULTAR CONTRIBUYENTE
    // ==========================================

    echo "\nIngrese CUIT a consultar";
    echo " [{$arca->cuit()}]: ";

    $cuit = trim((string) fgets(STDIN));

    if ($cuit === '') {
        $cuit = $arca->cuit();
    }

    echo "\nConsultando padrón...\n\n";

    $person = $padron->getPerson($cuit);

    // ==========================================
    // DATOS GENERALES
    // ==========================================

    echo "==========================================\n";
    echo " DATOS GENERALES\n";
    echo "==========================================\n\n";

    print_r($person['datosGenerales'] ?? []);

    // ==========================================
    // MONOTRIBUTO
    // ==========================================

    echo "\n==========================================\n";
    echo " MONOTRIBUTO\n";
    echo "==========================================\n\n";

    print_r(
        $person['datosMonotributo']
            ?? $person['errorMonotributo']
            ?? 'Sin información disponible.'
    );

    // ==========================================
    // RÉGIMEN GENERAL
    // ==========================================

    echo "\n==========================================\n";
    echo " RÉGIMEN GENERAL\n";
    echo "==========================================\n\n";

    print_r(
        $person['datosRegimenGeneral']
            ?? $person['errorRegimenGeneral']
            ?? 'Sin información disponible.'
    );

    // ==========================================
    // RESPUESTA COMPLETA
    // ==========================================

    echo "\n==========================================\n";
    echo " RESPUESTA COMPLETA JSON\n";
    echo "==========================================\n\n";

    echo json_encode(
        $person,
        JSON_PRETTY_PRINT
            | JSON_UNESCAPED_UNICODE
            | JSON_UNESCAPED_SLASHES
            | JSON_THROW_ON_ERROR,
    );

    echo "\n\nConsulta realizada correctamente.\n";

    exit(0);
} catch (WebServiceException $exception) {
    echo "\nERROR DEL SERVICIO WEB\n\n";

    echo "Servicio: {$exception->getService()}\n";
    echo "Operación: {$exception->getOperation()}\n";
    echo "Mensaje: {$exception->getMessage()}\n";

    echo "\nErrores:\n";

    print_r($exception->getErrors());

    exit(1);
} catch (ArcaException $exception) {
    echo "\nERROR DE ARCA SDK\n\n";

    echo "Clase: " . get_class($exception) . "\n";
    echo "Código: {$exception->getCode()}\n";
    echo "Mensaje: {$exception->getMessage()}\n";

    exit(1);
} catch (Throwable $exception) {
    echo "\nERROR INESPERADO\n\n";

    echo "Clase: " . get_class($exception) . "\n";
    echo "Mensaje: {$exception->getMessage()}\n";

    exit(1);
}
