<?php

declare(strict_types=1);

namespace Webso\Arca\Auth;

use InvalidArgumentException;
use RuntimeException;

final readonly class CmsSigner
{
    public function __construct(
        private CertificateManager $certificateManager
    ) {}

    // ==========================================
    // FIRMAR SOLICITUD XML
    // ==========================================

    public function sign(string $xml): string
    {
        if (trim($xml) === '') {
            throw new InvalidArgumentException(
                'El documento XML no puede estar vacío.'
            );
        }

        // ==========================================
        // VALIDAR VIGENCIA DEL CERTIFICADO
        // ==========================================

        $this->certificateManager->assertValid();

        $inputFile = null;

        $outputFile = null;

        try {

            // ==========================================
            // CREAR ARCHIVOS TEMPORALES
            // ==========================================

            $inputFile = $this->createTemporaryFile(
                'arca_tra_'
            );

            $outputFile = $this->createTemporaryFile(
                'arca_cms_'
            );

            // ==========================================
            // ESCRIBIR SOLICITUD XML
            // ==========================================

            $this->writeFile(
                $inputFile,
                $xml
            );

            // ==========================================
            // GENERAR CMS FIRMADO
            // ==========================================

            $signed = @openssl_cms_sign(
                $inputFile,
                $outputFile,
                $this->certificateManager->certificate(),
                $this->certificateManager->privateKey(),
                null,
                OPENSSL_CMS_BINARY,
                OPENSSL_ENCODING_DER
            );

            if (!$signed) {
                throw new RuntimeException(
                    'No se pudo firmar digitalmente '
                        . 'la solicitud de acceso.'
                );
            }

            // ==========================================
            // LEER CMS GENERADO
            // ==========================================

            $cms = $this->readFile($outputFile);

            // ==========================================
            // CODIFICAR EN BASE64
            // ==========================================

            return base64_encode($cms);
        } finally {

            // ==========================================
            // ELIMINAR ARCHIVOS TEMPORALES
            // ==========================================

            $this->deleteTemporaryFile($inputFile);

            $this->deleteTemporaryFile($outputFile);
        }
    }

    // ==========================================
    // CREAR ARCHIVO TEMPORAL
    // ==========================================

    private function createTemporaryFile(
        string $prefix
    ): string {

        $path = @tempnam(
            sys_get_temp_dir(),
            $prefix
        );

        if ($path === false) {
            throw new RuntimeException(
                'No se pudo crear un archivo temporal '
                    . 'para la firma digital.'
            );
        }

        return $path;
    }

    // ==========================================
    // ESCRIBIR ARCHIVO
    // ==========================================

    private function writeFile(
        string $path,
        string $contents
    ): void {

        $written = @file_put_contents(
            $path,
            $contents,
            LOCK_EX
        );

        if (
            $written === false
            || $written !== strlen($contents)
        ) {
            throw new RuntimeException(
                'No se pudo almacenar temporalmente '
                    . 'la solicitud XML.'
            );
        }
    }

    // ==========================================
    // LEER ARCHIVO
    // ==========================================

    private function readFile(string $path): string
    {
        $contents = @file_get_contents($path);

        if (
            $contents === false
            || $contents === ''
        ) {
            throw new RuntimeException(
                'No se pudo recuperar el mensaje CMS firmado.'
            );
        }

        return $contents;
    }

    // ==========================================
    // ELIMINAR ARCHIVO TEMPORAL
    // ==========================================

    private function deleteTemporaryFile(
        ?string $path
    ): void {

        if ($path !== null && is_file($path)) {
            @unlink($path);
        }
    }
}
