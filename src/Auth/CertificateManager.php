<?php

declare(strict_types=1);

namespace Webso\Arca\Auth;

use DateTimeImmutable;
use DateTimeZone;
use OpenSSLAsymmetricKey;
use OpenSSLCertificate;
use Webso\Arca\Configuration\ArcaConfig;
use Webso\Arca\Exceptions\CertificateException;
use Webso\Arca\Exceptions\ValidationException;

final class CertificateManager
{
    private OpenSSLCertificate $certificate;

    private OpenSSLAsymmetricKey $privateKey;

    private DateTimeImmutable $validFrom;

    private DateTimeImmutable $validTo;

    private string $fingerprint;

    // ==========================================
    // CONSTRUCTOR
    // ==========================================

    public function __construct(ArcaConfig $config)
    {
        $this->certificate = $this->loadCertificate(
            $config->certificatePath
        );

        $this->privateKey = $this->loadPrivateKey($config);

        $this->validateKeyPair();

        $this->loadCertificateInformation();

        $this->assertValid();
    }

    // ==========================================
    // CARGAR CERTIFICADO
    // ==========================================

    private function loadCertificate(
        string $path
    ): OpenSSLCertificate {

        $contents = $this->readFile(
            path: $path,
            description: 'certificado digital',
            notFoundCode: CertificateException::CERTIFICATE_NOT_FOUND,
            readErrorCode: CertificateException::CERTIFICATE_READ_ERROR,
        );

        $certificate = @openssl_x509_read($contents);

        if ($certificate === false) {
            throw new CertificateException(
                'No se pudo interpretar el certificado digital.',
                CertificateException::INVALID_CERTIFICATE,
            );
        }

        return $certificate;
    }

    // ==========================================
    // CARGAR CLAVE PRIVADA
    // ==========================================

    private function loadPrivateKey(
        ArcaConfig $config
    ): OpenSSLAsymmetricKey {

        $contents = $this->readFile(
            path: $config->privateKeyPath,
            description: 'clave privada',
            notFoundCode: CertificateException::PRIVATE_KEY_NOT_FOUND,
            readErrorCode: CertificateException::PRIVATE_KEY_READ_ERROR,
        );

        $privateKey = @openssl_pkey_get_private(
            $contents,
            $config->privateKeyPassword() ?? ''
        );

        unset($contents);

        if ($privateKey === false) {
            throw new CertificateException(
                'No se pudo cargar la clave privada. '
                    . 'Verificá el archivo y su contraseña.',
                CertificateException::INVALID_PRIVATE_KEY,
            );
        }

        return $privateKey;
    }

    // ==========================================
    // LEER ARCHIVO
    // ==========================================

    private function readFile(
        string $path,
        string $description,
        int $notFoundCode,
        int $readErrorCode,
    ): string {

        $resolvedPath = realpath($path);

        if (
            $resolvedPath === false
            || !is_file($resolvedPath)
        ) {
            throw new CertificateException(
                "No se encontró el archivo de {$description}.",
                $notFoundCode,
            );
        }

        if (!is_readable($resolvedPath)) {
            throw new CertificateException(
                "No se tienen permisos de lectura "
                    . "sobre el archivo de {$description}.",
                $readErrorCode,
            );
        }

        $contents = @file_get_contents($resolvedPath);

        if (
            $contents === false
            || trim($contents) === ''
        ) {
            throw new CertificateException(
                "El archivo de {$description} está vacío "
                    . 'o no pudo leerse.',
                $readErrorCode,
            );
        }

        return $contents;
    }

    // ==========================================
    // VALIDAR CERTIFICADO Y CLAVE PRIVADA
    // ==========================================

    private function validateKeyPair(): void
    {
        if (!openssl_x509_check_private_key(
            $this->certificate,
            $this->privateKey
        )) {
            throw new CertificateException(
                'La clave privada no corresponde '
                    . 'al certificado digital.',
                CertificateException::KEY_MISMATCH,
            );
        }
    }

    // ==========================================
    // INFORMACIÓN DEL CERTIFICADO
    // ==========================================

    private function loadCertificateInformation(): void
    {
        $information = openssl_x509_parse(
            $this->certificate
        );

        if ($information === false) {
            throw new CertificateException(
                'No se pudo obtener la información '
                    . 'del certificado digital.',
                CertificateException::INVALID_CERTIFICATE,
            );
        }

        if (
            !isset(
                $information['validFrom_time_t'],
                $information['validTo_time_t']
            )
        ) {
            throw new CertificateException(
                'El certificado no contiene fechas '
                    . 'de validez reconocibles.',
                CertificateException::INVALID_CERTIFICATE,
            );
        }

        $this->validFrom = new DateTimeImmutable(
            '@' . $information['validFrom_time_t']
        );

        $this->validTo = new DateTimeImmutable(
            '@' . $information['validTo_time_t']
        );

        $fingerprint = openssl_x509_fingerprint(
            $this->certificate,
            'sha256'
        );

        if ($fingerprint === false) {
            throw new CertificateException(
                'No se pudo calcular la huella digital '
                    . 'del certificado.',
                CertificateException::INVALID_CERTIFICATE,
            );
        }

        $this->fingerprint = $fingerprint;
    }

    // ==========================================
    // VALIDAR VIGENCIA
    // ==========================================

    public function assertValid(
        ?DateTimeImmutable $date = null
    ): void {

        $date ??= new DateTimeImmutable(
            'now',
            new DateTimeZone('UTC')
        );

        if ($date < $this->validFrom) {
            throw new CertificateException(
                'El certificado digital todavía '
                    . 'no se encuentra vigente.',
                CertificateException::CERTIFICATE_NOT_YET_VALID,
            );
        }

        if ($date >= $this->validTo) {
            throw new CertificateException(
                'El certificado digital se encuentra vencido.',
                CertificateException::CERTIFICATE_EXPIRED,
            );
        }
    }

    // ==========================================
    // CERTIFICADO
    // ==========================================

    public function certificate(): OpenSSLCertificate
    {
        return $this->certificate;
    }

    // ==========================================
    // CLAVE PRIVADA
    // ==========================================

    public function privateKey(): OpenSSLAsymmetricKey
    {
        return $this->privateKey;
    }

    // ==========================================
    // FECHA DE INICIO DE VIGENCIA
    // ==========================================

    public function validFrom(): DateTimeImmutable
    {
        return $this->validFrom;
    }

    // ==========================================
    // FECHA DE VENCIMIENTO
    // ==========================================

    public function expiresAt(): DateTimeImmutable
    {
        return $this->validTo;
    }

    // ==========================================
    // VERIFICAR VENCIMIENTO
    // ==========================================

    public function isExpired(): bool
    {
        return new DateTimeImmutable('now') >= $this->validTo;
    }

    // ==========================================
    // DÍAS RESTANTES
    // ==========================================

    public function daysUntilExpiration(): int
    {
        $remaining = $this->validTo->getTimestamp()
            - time();

        return max(
            0,
            (int) ceil($remaining / 86400)
        );
    }

    // ==========================================
    // PRÓXIMO A VENCER
    // ==========================================

    public function isExpiring(int $days = 30): bool
    {
        if ($days < 0) {
            throw new ValidationException(
                'La cantidad de días no puede ser negativa.',
                ValidationException::INVALID_FIELD,
            );
        }

        $limit = new DateTimeImmutable(
            'now',
            new DateTimeZone('UTC')
        );

        $limit = $limit->modify("+{$days} days");

        return $this->validTo <= $limit;
    }

    // ==========================================
    // HUELLA DIGITAL
    // ==========================================

    public function fingerprint(): string
    {
        return $this->fingerprint;
    }

    // ==========================================
    // INFORMACIÓN GENERAL
    // ==========================================

    public function information(): array
    {
        return [
            'fingerprint' => $this->fingerprint(),

            'valid_from' => $this->validFrom()
                ->format(DATE_ATOM),

            'expires_at' => $this->expiresAt()
                ->format(DATE_ATOM),

            'expired' => $this->isExpired(),

            'days_until_expiration' =>
            $this->daysUntilExpiration(),

            'expiring_soon' => $this->isExpiring(),
        ];
    }

    // ==========================================
    // INFORMACIÓN DE DEPURACIÓN
    // ==========================================

    public function __debugInfo(): array
    {
        return $this->information();
    }
}
