<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | CUIT del contribuyente
    |--------------------------------------------------------------------------
    |
    | CUIT de la persona o empresa en cuyo nombre se realizarán las
    | operaciones ante ARCA.
    |
    | Puede indicarse con o sin guiones.
    |
    | Ejemplo: '20123456789'
    |
    */

    'cuit' => '',

    /*
    |--------------------------------------------------------------------------
    | Entorno de operación
    |--------------------------------------------------------------------------
    |
    | Determina contra qué entorno de ARCA se realizarán las solicitudes.
    |
    | false: Homologación (entorno de pruebas).
    | true:  Producción (operaciones fiscales reales).
    |
    | Se recomienda utilizar homologación durante el desarrollo y las
    | pruebas de integración.
    |
    */

    'production' => false,

    /*
    |--------------------------------------------------------------------------
    | Certificado digital
    |--------------------------------------------------------------------------
    |
    | Ruta del certificado digital emitido por ARCA.
    |
    | Este certificado se obtiene luego de presentar una solicitud
    | de certificado (CSR) en el portal correspondiente de ARCA.
    |
    | Debe corresponder al entorno de operación seleccionado.
    |
    | Se recomienda utilizar una ruta absoluta.
    |
    | Ejemplo en Linux:
    | /var/www/mi-proyecto/storage/arca/certificates/certificate.crt
    |
    | Ejemplo en Windows:
    | C:/mi-proyecto/storage/arca/certificates/certificate.crt
    |
    */

    'certificate_path' => '',

    /*
    |--------------------------------------------------------------------------
    | Clave privada
    |--------------------------------------------------------------------------
    |
    | Ruta de la clave privada utilizada para generar la solicitud
    | de certificado (CSR).
    |
    | La clave privada debe corresponder al certificado digital
    | indicado anteriormente.
    |
    | Este archivo es confidencial. Nunca debe compartirse, enviarse
    | a terceros ni almacenarse en directorios de acceso público.
    |
    | Ejemplo:
    | /var/www/mi-proyecto/storage/arca/certificates/private.key
    |
    */

    'private_key_path' => '',

    /*
    |--------------------------------------------------------------------------
    | Contraseña de la clave privada
    |--------------------------------------------------------------------------
    |
    | Contraseña utilizada para proteger la clave privada, en caso
    | de que haya sido generada con protección mediante contraseña.
    |
    | Si la clave privada no tiene contraseña, mantener el valor null.
    |
    | Se recomienda obtener este valor desde una variable de entorno
    | o un gestor de secretos y no escribir contraseñas directamente
    | en archivos de configuración versionados.
    |
    */

    'private_key_password' => null,

    /*
    |--------------------------------------------------------------------------
    | Directorio de almacenamiento
    |--------------------------------------------------------------------------
    |
    | Directorio privado donde el SDK almacenará sus archivos de trabajo,
    | principalmente los tickets de acceso (TA) y archivos de bloqueo.
    |
    | El SDK organizará los archivos de homologación y producción
    | en directorios independientes.
    |
    | El proceso PHP debe contar con permisos de lectura y escritura
    | sobre este directorio.
    |
    | No utilizar directorios públicos ni ubicaciones dentro de vendor/.
    |
    | Ejemplo en Laravel:
    | storage_path('app/private/arca')
    |
    | Ejemplo en PHP puro:
    | __DIR__ . '/../storage/arca'
    |
    | Ejemplo en Linux:
    | /var/www/mi-proyecto/storage/arca
    |
    */

    'storage_path' => '',

];
