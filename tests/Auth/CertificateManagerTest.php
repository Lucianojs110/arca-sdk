<?php

declare(strict_types=1);

namespace Webso\Arca\Tests\Auth;

use DateTimeImmutable;
use OpenSSLAsymmetricKey;
use OpenSSLCertificate;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Webso\Arca\Auth\CertificateManager;
use Webso\Arca\Configuration\ArcaConfig;
use Webso\Arca\Exceptions\CertificateException;
use Webso\Arca\Exceptions\ValidationException;

final class CertificateManagerTest extends TestCase
{
    private static string $directory;

    private static string $certificatePath;

    private static string $privateKeyPath;

    private static string $encryptedKeyPath;

    private static string $differentKeyPath;

    private const PASSWORD = 'test-private-key-password';

    // ==========================================
    // PREPARAR CERTIFICADOS TEMPORALES
    // ==========================================

    public static function setUpBeforeClass(): void
    {
        self::$directory = sys_get_temp_dir()
            . DIRECTORY_SEPARATOR
            . 'arca-sdk-tests-'
            . bin2hex(random_bytes(8));

        if (!mkdir(self::$directory, 0700, true)) {
            throw new \RuntimeException(
                'Could not create temporary test directory.',
            );
        }

        self::$certificatePath = self::$directory
            . DIRECTORY_SEPARATOR
            . 'certificate.crt';

        self::$privateKeyPath = self::$directory
            . DIRECTORY_SEPARATOR
            . 'private.key';

        self::$encryptedKeyPath = self::$directory
            . DIRECTORY_SEPARATOR
            . 'encrypted.key';

        self::$differentKeyPath = self::$directory
            . DIRECTORY_SEPARATOR
            . 'different.key';

        try {
            self::generateCertificates();
        } catch (\Throwable $exception) {
            self::tearDownAfterClass();

            throw $exception;
        }
    }

    private static function generateCertificates(): void
    {
        $options = [
            'private_key_bits' => 2048,
            'private_key_type' => OPENSSL_KEYTYPE_RSA,
            'digest_alg' => 'sha256',
        ];

        $privateKey = openssl_pkey_new($options);

        if ($privateKey === false) {
            throw new \RuntimeException(
                'Could not generate test private key: '
                    . openssl_error_string(),
            );
        }

        $csr = openssl_csr_new(
            [
                'commonName' => 'ARCA SDK Test',
                'organizationName' => 'Webso',
                'countryName' => 'AR',
            ],
            $privateKey,
            $options,
        );

        if ($csr === false) {
            throw new \RuntimeException(
                'Could not generate test CSR: '
                    . openssl_error_string(),
            );
        }

        $certificate = openssl_csr_sign(
            $csr,
            null,
            $privateKey,
            90,
            $options,
        );

        if ($certificate === false) {
            throw new \RuntimeException(
                'Could not generate test certificate: '
                    . openssl_error_string(),
            );
        }

        if (!openssl_x509_export_to_file(
            $certificate,
            self::$certificatePath,
        )) {
            throw new \RuntimeException(
                'Could not export test certificate.',
            );
        }

        if (!openssl_pkey_export_to_file(
            $privateKey,
            self::$privateKeyPath,
            null,
            $options,
        )) {
            throw new \RuntimeException(
                'Could not export test private key.',
            );
        }

        if (!openssl_pkey_export_to_file(
            $privateKey,
            self::$encryptedKeyPath,
            self::PASSWORD,
            $options,
        )) {
            throw new \RuntimeException(
                'Could not export encrypted private key.',
            );
        }

        $differentKey = openssl_pkey_new($options);

        if ($differentKey === false) {
            throw new \RuntimeException(
                'Could not generate second private key.',
            );
        }

        if (!openssl_pkey_export_to_file(
            $differentKey,
            self::$differentKeyPath,
            null,
            $options,
        )) {
            throw new \RuntimeException(
                'Could not export second private key.',
            );
        }
    }

    // ==========================================
    // LIMPIAR ARCHIVOS TEMPORALES
    // ==========================================

    public static function tearDownAfterClass(): void
    {
        if (
            !isset(self::$directory)
            || !is_dir(self::$directory)
        ) {
            return;
        }

        foreach (
            glob(self::$directory . DIRECTORY_SEPARATOR . '*') ?: []
            as $file
        ) {
            if (is_file($file)) {
                unlink($file);
            }
        }

        rmdir(self::$directory);
    }

    // ==========================================
    // CONFIGURACION DE PRUEBA
    // ==========================================

    private function config(
        ?string $certificatePath = null,
        ?string $privateKeyPath = null,
        ?string $password = null,
    ): ArcaConfig {
        return new ArcaConfig(
            cuit: '20123456786',
            certificatePath: $certificatePath
                ?? self::$certificatePath,
            privateKeyPath: $privateKeyPath
                ?? self::$privateKeyPath,
            production: false,
            privateKeyPassword: $password,
            storagePath: self::$directory,
        );
    }

    private function manager(): CertificateManager
    {
        return new CertificateManager($this->config());
    }

    private function temporaryFile(
        string $name,
        string $contents,
    ): string {
        $path = self::$directory
            . DIRECTORY_SEPARATOR
            . $name;

        if (file_put_contents($path, $contents) === false) {
            throw new \RuntimeException(
                'Could not write temporary test file.',
            );
        }

        return $path;
    }

    // ==========================================
    // CARGAR CERTIFICADO Y CLAVE
    // ==========================================

    public function testLoadsValidCertificate(): void
    {
        self::assertInstanceOf(
            OpenSSLCertificate::class,
            $this->manager()->certificate(),
        );
    }

    public function testLoadsValidPrivateKey(): void
    {
        self::assertInstanceOf(
            OpenSSLAsymmetricKey::class,
            $this->manager()->privateKey(),
        );
    }

    public function testCertificateMatchesPrivateKey(): void
    {
        $manager = $this->manager();

        self::assertTrue(
            openssl_x509_check_private_key(
                $manager->certificate(),
                $manager->privateKey(),
            ),
        );
    }

    // ==========================================
    // ARCHIVOS INEXISTENTES
    // ==========================================

    public function testRejectsMissingCertificate(): void
    {
        $this->expectException(
            CertificateException::class,
        );

        $this->expectExceptionCode(
            CertificateException::CERTIFICATE_NOT_FOUND,
        );

        new CertificateManager(
            $this->config(
                certificatePath: self::$directory
                    . DIRECTORY_SEPARATOR
                    . 'missing.crt',
            ),
        );
    }

    public function testRejectsMissingPrivateKey(): void
    {
        $this->expectException(
            CertificateException::class,
        );

        $this->expectExceptionCode(
            CertificateException::PRIVATE_KEY_NOT_FOUND,
        );

        new CertificateManager(
            $this->config(
                privateKeyPath: self::$directory
                    . DIRECTORY_SEPARATOR
                    . 'missing.key',
            ),
        );
    }

    public function testRejectsDirectoryAsCertificate(): void
    {
        $this->expectException(
            CertificateException::class,
        );

        $this->expectExceptionCode(
            CertificateException::CERTIFICATE_NOT_FOUND,
        );

        new CertificateManager(
            $this->config(
                certificatePath: self::$directory,
            ),
        );
    }

    public function testRejectsDirectoryAsPrivateKey(): void
    {
        $this->expectException(
            CertificateException::class,
        );

        $this->expectExceptionCode(
            CertificateException::PRIVATE_KEY_NOT_FOUND,
        );

        new CertificateManager(
            $this->config(
                privateKeyPath: self::$directory,
            ),
        );
    }

    // ==========================================
    // ARCHIVOS VACIOS
    // ==========================================

    #[DataProvider('emptyContentsProvider')]
    public function testRejectsEmptyCertificate(
        string $contents,
    ): void {
        $path = $this->temporaryFile(
            'empty.crt',
            $contents,
        );

        $this->expectException(
            CertificateException::class,
        );

        $this->expectExceptionCode(
            CertificateException::CERTIFICATE_READ_ERROR,
        );

        new CertificateManager(
            $this->config(certificatePath: $path),
        );
    }

    #[DataProvider('emptyContentsProvider')]
    public function testRejectsEmptyPrivateKey(
        string $contents,
    ): void {
        $path = $this->temporaryFile(
            'empty.key',
            $contents,
        );

        $this->expectException(
            CertificateException::class,
        );

        $this->expectExceptionCode(
            CertificateException::PRIVATE_KEY_READ_ERROR,
        );

        new CertificateManager(
            $this->config(privateKeyPath: $path),
        );
    }

    public static function emptyContentsProvider(): array
    {
        return [
            'empty' => [''],
            'whitespace' => ['   '],
            'newlines' => ["\n\r\t"],
        ];
    }

    // ==========================================
    // ARCHIVOS INVALIDOS
    // ==========================================

    public function testRejectsInvalidCertificate(): void
    {
        $path = $this->temporaryFile(
            'invalid.crt',
            'invalid certificate contents',
        );

        $this->expectException(
            CertificateException::class,
        );

        $this->expectExceptionCode(
            CertificateException::INVALID_CERTIFICATE,
        );

        new CertificateManager(
            $this->config(certificatePath: $path),
        );
    }

    public function testRejectsInvalidPrivateKey(): void
    {
        $path = $this->temporaryFile(
            'invalid.key',
            'invalid private key contents',
        );

        $this->expectException(
            CertificateException::class,
        );

        $this->expectExceptionCode(
            CertificateException::INVALID_PRIVATE_KEY,
        );

        new CertificateManager(
            $this->config(privateKeyPath: $path),
        );
    }

    public function testRejectsMismatchedPrivateKey(): void
    {
        $this->expectException(
            CertificateException::class,
        );

        $this->expectExceptionCode(
            CertificateException::KEY_MISMATCH,
        );

        new CertificateManager(
            $this->config(
                privateKeyPath: self::$differentKeyPath,
            ),
        );
    }

    // ==========================================
    // CLAVES PROTEGIDAS CON CONTRASENA
    // ==========================================

    public function testLoadsEncryptedPrivateKey(): void
    {
        $manager = new CertificateManager(
            $this->config(
                privateKeyPath: self::$encryptedKeyPath,
                password: self::PASSWORD,
            ),
        );

        self::assertInstanceOf(
            OpenSSLAsymmetricKey::class,
            $manager->privateKey(),
        );

        self::assertTrue(
            openssl_x509_check_private_key(
                $manager->certificate(),
                $manager->privateKey(),
            ),
        );
    }

    public function testRejectsIncorrectPrivateKeyPassword(): void
    {
        $this->expectException(
            CertificateException::class,
        );

        $this->expectExceptionCode(
            CertificateException::INVALID_PRIVATE_KEY,
        );

        new CertificateManager(
            $this->config(
                privateKeyPath: self::$encryptedKeyPath,
                password: 'incorrect-password',
            ),
        );
    }

    public function testRejectsMissingPrivateKeyPassword(): void
    {
        $this->expectException(
            CertificateException::class,
        );

        $this->expectExceptionCode(
            CertificateException::INVALID_PRIVATE_KEY,
        );

        new CertificateManager(
            $this->config(
                privateKeyPath: self::$encryptedKeyPath,
            ),
        );
    }

    // ==========================================
    // FECHAS DEL CERTIFICADO
    // ==========================================

    public function testReturnsCertificateValidityDates(): void
    {
        $manager = $this->manager();

        self::assertInstanceOf(
            DateTimeImmutable::class,
            $manager->validFrom(),
        );

        self::assertInstanceOf(
            DateTimeImmutable::class,
            $manager->expiresAt(),
        );

        self::assertGreaterThan(
            $manager->validFrom()->getTimestamp(),
            $manager->expiresAt()->getTimestamp(),
        );
    }

    public function testReturnsActualCertificateDates(): void
    {
        $manager = $this->manager();

        $information = openssl_x509_parse(
            $manager->certificate(),
        );

        self::assertIsArray($information);

        self::assertSame(
            $information['validFrom_time_t'],
            $manager->validFrom()->getTimestamp(),
        );

        self::assertSame(
            $information['validTo_time_t'],
            $manager->expiresAt()->getTimestamp(),
        );
    }

    public function testCertificateHasExpectedLifetime(): void
    {
        $manager = $this->manager();

        self::assertSame(
            90 * 86400,
            $manager->expiresAt()->getTimestamp()
                - $manager->validFrom()->getTimestamp(),
        );
    }

    // ==========================================
    // VALIDAR VIGENCIA
    // ==========================================

    public function testAcceptsCurrentlyValidCertificate(): void
    {
        $manager = $this->manager();

        $manager->assertValid();

        self::assertFalse($manager->isExpired());
    }

    public function testAcceptsExactValidityStart(): void
    {
        $manager = $this->manager();

        $manager->assertValid(
            $manager->validFrom(),
        );

        self::assertFalse($manager->isExpired());
    }

    public function testAcceptsOneSecondBeforeExpiration(): void
    {
        $manager = $this->manager();

        $manager->assertValid(
            $manager->expiresAt()->modify('-1 second'),
        );

        self::assertFalse($manager->isExpired());
    }

    public function testRejectsCertificateBeforeValidity(): void
    {
        $manager = $this->manager();

        $this->expectException(
            CertificateException::class,
        );

        $this->expectExceptionCode(
            CertificateException::CERTIFICATE_NOT_YET_VALID,
        );

        $manager->assertValid(
            $manager->validFrom()->modify('-1 second'),
        );
    }

    public function testRejectsExactExpirationTime(): void
    {
        $manager = $this->manager();

        $this->expectException(
            CertificateException::class,
        );

        $this->expectExceptionCode(
            CertificateException::CERTIFICATE_EXPIRED,
        );

        $manager->assertValid(
            $manager->expiresAt(),
        );
    }

    public function testRejectsCertificateAfterExpiration(): void
    {
        $manager = $this->manager();

        $this->expectException(
            CertificateException::class,
        );

        $this->expectExceptionCode(
            CertificateException::CERTIFICATE_EXPIRED,
        );

        $manager->assertValid(
            $manager->expiresAt()->modify('+1 second'),
        );
    }

    // ==========================================
    // DIAS RESTANTES
    // ==========================================

    public function testCalculatesDaysUntilExpiration(): void
    {
        $manager = $this->manager();

        self::assertSame(
            90,
            $manager->daysUntilExpiration(),
        );
    }

    public function testCertificateIsNotExpired(): void
    {
        self::assertFalse(
            $this->manager()->isExpired(),
        );
    }

    // ==========================================
    // PROXIMO A VENCER
    // ==========================================

    public function testCertificateIsNotExpiringByDefault(): void
    {
        self::assertFalse(
            $this->manager()->isExpiring(),
        );
    }

    #[DataProvider('expirationThresholdProvider')]
    public function testDeterminesExpirationThreshold(
        int $days,
        bool $expected,
    ): void {
        self::assertSame(
            $expected,
            $this->manager()->isExpiring($days),
        );
    }

    public static function expirationThresholdProvider(): array
    {
        return [
            'zero days' => [0, false],
            'one day' => [1, false],
            'thirty days' => [30, false],
            'sixty days' => [60, false],
            'eighty nine days' => [89, false],
            'ninety days' => [90, true],
            'one hundred days' => [100, true],
        ];
    }

    public function testRejectsNegativeExpirationThreshold(): void
    {
        $this->expectException(
            ValidationException::class,
        );

        $this->expectExceptionCode(
            ValidationException::INVALID_FIELD,
        );

        $this->manager()->isExpiring(-1);
    }

    // ==========================================
    // HUELLA DIGITAL
    // ==========================================

    public function testReturnsSha256Fingerprint(): void
    {
        $fingerprint = $this->manager()->fingerprint();

        self::assertMatchesRegularExpression(
            '/\A[a-f0-9]{64}\z/',
            $fingerprint,
        );
    }

    public function testFingerprintMatchesOpenSsl(): void
    {
        $manager = $this->manager();

        self::assertSame(
            openssl_x509_fingerprint(
                $manager->certificate(),
                'sha256',
            ),
            $manager->fingerprint(),
        );
    }

    public function testFingerprintIsConsistent(): void
    {
        self::assertSame(
            $this->manager()->fingerprint(),
            $this->manager()->fingerprint(),
        );
    }

    public function testFingerprintDoesNotDependOnKeyPassword(): void
    {
        $manager = new CertificateManager(
            $this->config(
                privateKeyPath: self::$encryptedKeyPath,
                password: self::PASSWORD,
            ),
        );

        self::assertSame(
            $this->manager()->fingerprint(),
            $manager->fingerprint(),
        );
    }

    // ==========================================
    // INFORMACION GENERAL
    // ==========================================

    public function testReturnsCertificateInformation(): void
    {
        $manager = $this->manager();

        $information = $manager->information();

        self::assertSame(
            [
                'fingerprint',
                'valid_from',
                'expires_at',
                'expired',
                'days_until_expiration',
                'expiring_soon',
            ],
            array_keys($information),
        );

        self::assertSame(
            $manager->fingerprint(),
            $information['fingerprint'],
        );

        self::assertSame(
            $manager->validFrom()->format(DATE_ATOM),
            $information['valid_from'],
        );

        self::assertSame(
            $manager->expiresAt()->format(DATE_ATOM),
            $information['expires_at'],
        );

        self::assertFalse($information['expired']);

        self::assertSame(
            90,
            $information['days_until_expiration'],
        );

        self::assertFalse($information['expiring_soon']);
    }

    // ==========================================
    // SEGURIDAD
    // ==========================================

    public function testDebugInformationMatchesPublicInformation(): void
    {
        $manager = $this->manager();

        self::assertSame(
            $manager->information(),
            $manager->__debugInfo(),
        );
    }

    public function testDebugInformationDoesNotExposePrivateKey(): void
    {
        $manager = new CertificateManager(
            $this->config(
                privateKeyPath: self::$encryptedKeyPath,
                password: self::PASSWORD,
            ),
        );

        $debug = $manager->__debugInfo();

        self::assertArrayNotHasKey(
            'privateKey',
            $debug,
        );

        self::assertArrayNotHasKey(
            'certificate',
            $debug,
        );

        self::assertArrayNotHasKey(
            'password',
            $debug,
        );

        self::assertNotContains(
            self::PASSWORD,
            $debug,
        );
    }

    public function testVarDumpDoesNotExposePrivateKey(): void
    {
        $manager = new CertificateManager(
            $this->config(
                privateKeyPath: self::$encryptedKeyPath,
                password: self::PASSWORD,
            ),
        );

        ob_start();

        try {
            var_dump($manager);

            $output = (string) ob_get_contents();
        } finally {
            ob_end_clean();
        }

        self::assertStringNotContainsString(
            self::PASSWORD,
            $output,
        );

        self::assertStringNotContainsString(
            'PRIVATE KEY',
            $output,
        );

        self::assertStringNotContainsString(
            'OpenSSLAsymmetricKey',
            $output,
        );

        self::assertStringContainsString(
            $manager->fingerprint(),
            $output,
        );
    }
}
