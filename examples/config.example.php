<?php

declare(strict_types=1);

return [

    // CUIT del contribuyente.
    'cuit' => '',

    // Entorno de homologación.
    'production' => false,

    // Certificado digital emitido por ARCA.
    'certificate_path' => __DIR__ . '/certificates/homologation/certificate.crt',

    // Clave privada.
    'private_key_path' => __DIR__ . '/certificates/homologation/private.key',

    // La clave privada no tiene contraseña.
    'private_key_password' => null,

    // Directorio de almacenamiento.
    'storage_path' => __DIR__,

];
