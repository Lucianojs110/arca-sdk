<?php

declare(strict_types=1);

namespace Webso\Arca\Auth;

use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;
use OpenSSLAsymmetricKey;
use OpenSSLCertificate;
use RuntimeException;
use Webso\Arca\Configuration\ArcaConfig;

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
            $path,
            'certificado digital'
        );

        $certificate = @openssl_x509_read($contents);

        if ($certificate === false) {
            throw new RuntimeException(
                'No se pudo interpretar el certificado digital.'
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
            $config->privateKeyPath,
            'clave privada'
        );

        $privateKey = @openssl_pkey_get_private(
            $contents,
            $config->privateKeyPassword()
        );

        unset($contents);

        if ($privateKey === false) {
            throw new RuntimeException(
                'No se pudo cargar la clave privada. '
                . 'Verificá el archivo y su contraseña.'
            );
        }

        return $privateKey;
    }

    // ==========================================
    // LEER ARCHIVO
    // ==========================================

    private function readFile(
        string $path,
        string $description
    ): string {

        $resolvedPath = realpath($path);

        if (
            $resolvedPath === false
            || !is_file($resolvedPath)
            || !is_readable($resolvedPath)
        ) {
            throw new RuntimeException(
                "No se encontró el archivo de {$description} "
                . 'o no se tienen permisos de lectura.'
            );
        }

        $contents = @file_get_contents($resolvedPath);

        if (
            $contents === false
            || trim($contents) === ''
        ) {
            throw new RuntimeException(
                "El archivo de {$description} está vacío "
                . 'o no pudo leerse.'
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
            throw new RuntimeException(
                'La clave privada no corresponde '
                . 'al certificado digital.'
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
            throw new RuntimeException(
                'No se pudo obtener la información '
                . 'del certificado digital.'
            );
        }

        if (
            !isset(
                $information['validFrom_time_t'],
                $information['validTo_time_t']
            )
        ) {
            throw new RuntimeException(
                'El certificado no contiene fechas '
                . 'de validez reconocibles.'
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
            throw new RuntimeException(
                'No se pudo calcular la huella digital '
                . 'del certificado.'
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
            throw new RuntimeException(
                'El certificado digital todavía '
                . 'no se encuentra vigente.'
            );
        }

        if ($date >= $this->validTo) {
            throw new RuntimeException(
                'El certificado digital se encuentra vencido.'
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
            throw new InvalidArgumentException(
                'La cantidad de días no puede ser negativa.'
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