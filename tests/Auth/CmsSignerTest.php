<?php

declare(strict_types=1);

namespace Webso\Arca\Tests\Auth;

use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Webso\Arca\Auth\CertificateManager;
use Webso\Arca\Auth\CmsSigner;
use Webso\Arca\Auth\LoginTicketRequest;
use Webso\Arca\Configuration\ArcaConfig;
use Webso\Arca\Exceptions\ValidationException;

final class CmsSignerTest extends TestCase
{
    private static string $directory;

    private static string $certificatePath;

    private static string $privateKeyPath;

    private static string $encryptedKeyPath;

    private const PASSWORD = 'cms-test-password';

    // ==========================================
    // PREPARAR CERTIFICADOS TEMPORALES
    // ==========================================

    public static function setUpBeforeClass(): void
    {
        self::$directory = sys_get_temp_dir()
            . DIRECTORY_SEPARATOR
            . 'arca-cms-tests-'
            . bin2hex(random_bytes(8));

        if (!mkdir(self::$directory, 0700, true)) {
            throw new \RuntimeException(
                'Could not create temporary directory.',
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

        try {
            self::generateCertificate();
        } catch (\Throwable $exception) {
            self::tearDownAfterClass();

            throw $exception;
        }
    }

    private static function generateCertificate(): void
    {
        $options = [
            'private_key_bits' => 2048,
            'private_key_type' => OPENSSL_KEYTYPE_RSA,
            'digest_alg' => 'sha256',
        ];

        $privateKey = openssl_pkey_new($options);

        if ($privateKey === false) {
            throw new \RuntimeException(
                'Could not generate private key: '
                    . openssl_error_string(),
            );
        }

        $csr = openssl_csr_new(
            [
                'commonName' => 'ARCA SDK CMS Test',
                'organizationName' => 'Webso',
                'countryName' => 'AR',
            ],
            $privateKey,
            $options,
        );

        if ($csr === false) {
            throw new \RuntimeException(
                'Could not generate CSR: '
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
                'Could not generate certificate: '
                    . openssl_error_string(),
            );
        }

        if (!openssl_x509_export_to_file(
            $certificate,
            self::$certificatePath,
        )) {
            throw new \RuntimeException(
                'Could not export certificate.',
            );
        }

        if (!openssl_pkey_export_to_file(
            $privateKey,
            self::$privateKeyPath,
            null,
            $options,
        )) {
            throw new \RuntimeException(
                'Could not export private key.',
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

    private function certificateManager(
        bool $encrypted = false,
    ): CertificateManager {
        return new CertificateManager(
            new ArcaConfig(
                cuit: '20123456786',
                certificatePath: self::$certificatePath,
                privateKeyPath: $encrypted
                    ? self::$encryptedKeyPath
                    : self::$privateKeyPath,
                production: false,
                privateKeyPassword: $encrypted
                    ? self::PASSWORD
                    : null,
                storagePath: self::$directory,
            ),
        );
    }

    private function signer(
        bool $encrypted = false,
    ): CmsSigner {
        return new CmsSigner(
            $this->certificateManager($encrypted),
        );
    }

    private function xml(
        string $service = 'wsfe',
    ): string {
        return (new LoginTicketRequest())->build(
            $service,
            new DateTimeImmutable(
                '2026-01-01T12:00:00+00:00',
            ),
        );
    }

    private function temporaryFile(
        string $prefix,
    ): string {
        $path = tempnam(self::$directory, $prefix);

        if ($path === false) {
            throw new \RuntimeException(
                'Could not create temporary file.',
            );
        }

        return $path;
    }

    // ==========================================
    // DECODIFICAR CMS
    // ==========================================

    private function decodeCms(string $cms): string
    {
        $decoded = base64_decode($cms, true);

        self::assertNotFalse($decoded);
        self::assertNotSame('', $decoded);

        return $decoded;
    }

    // ==========================================
    // VERIFICAR FIRMA CRIPTOGRAFICA
    // ==========================================

    private function verifyAndExtract(
        string $cms,
    ): string {
        $input = $this->temporaryFile('verify_');
        $output = $this->temporaryFile('content_');

        try {
            $decoded = $this->decodeCms($cms);

            self::assertSame(
                strlen($decoded),
                file_put_contents($input, $decoded),
            );

            $verified = openssl_cms_verify(
                $input,
                OPENSSL_CMS_BINARY | OPENSSL_CMS_NOVERIFY,
                null,
                [],
                null,
                $output,
                null,
                null,
                OPENSSL_ENCODING_DER,
            );

            self::assertTrue(
                $verified,
                'CMS signature verification failed.',
            );

            $contents = file_get_contents($output);

            self::assertNotFalse($contents);

            return $contents;
        } finally {
            if (is_file($input)) {
                unlink($input);
            }

            if (is_file($output)) {
                unlink($output);
            }
        }
    }

    // ==========================================
    // GENERACION DE FIRMA
    // ==========================================

    public function testSignsXmlSuccessfully(): void
    {
        $cms = $this->signer()->sign(
            $this->xml(),
        );

        self::assertNotSame('', $cms);
    }

    public function testReturnsValidBase64(): void
    {
        $cms = $this->signer()->sign(
            $this->xml(),
        );

        $decoded = $this->decodeCms($cms);

        self::assertSame(
            $cms,
            base64_encode($decoded),
        );
    }

    public function testBase64DoesNotContainWhitespace(): void
    {
        $cms = $this->signer()->sign(
            $this->xml(),
        );

        self::assertDoesNotMatchRegularExpression(
            '/\s/',
            $cms,
        );
    }

    public function testReturnsBinaryDerEncodedCms(): void
    {
        $cms = $this->signer()->sign(
            $this->xml(),
        );

        $decoded = $this->decodeCms($cms);

        self::assertSame(
            0x30,
            ord($decoded[0]),
        );

        self::assertStringNotContainsString(
            '-----BEGIN CMS-----',
            $decoded,
        );
    }

    public function testSignedContentIsLargerThanOriginalXml(): void
    {
        $xml = $this->xml();

        $cms = $this->signer()->sign($xml);

        self::assertGreaterThan(
            strlen($xml),
            strlen($this->decodeCms($cms)),
        );
    }

    // ==========================================
    // VERIFICACION DE FIRMA
    // ==========================================

    public function testGeneratesCryptographicallyValidSignature(): void
    {
        $xml = $this->xml();

        $cms = $this->signer()->sign($xml);

        self::assertSame(
            $xml,
            $this->verifyAndExtract($cms),
        );
    }

    public function testPreservesOriginalXmlExactly(): void
    {
        $xml = "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n"
            . "<request>\n"
            . "    <service>wsfe</service>\n"
            . "</request>\n";

        $cms = $this->signer()->sign($xml);

        self::assertSame(
            $xml,
            $this->verifyAndExtract($cms),
        );
    }

    public function testPreservesUtf8Characters(): void
    {
        $xml = '<?xml version="1.0" encoding="UTF-8"?>'
            . '<request>Facturación electrónica — Argentina</request>';

        $cms = $this->signer()->sign($xml);

        self::assertSame(
            $xml,
            $this->verifyAndExtract($cms),
        );
    }

    public function testPreservesWindowsLineEndings(): void
    {
        $xml = "<?xml version=\"1.0\"?>\r\n"
            . "<request>\r\n"
            . "    <service>wsfe</service>\r\n"
            . "</request>\r\n";

        $cms = $this->signer()->sign($xml);

        self::assertSame(
            $xml,
            $this->verifyAndExtract($cms),
        );
    }

    public function testPreservesLeadingAndTrailingWhitespace(): void
    {
        $xml = "  \n<request>wsfe</request>\n  ";

        $cms = $this->signer()->sign($xml);

        self::assertSame(
            $xml,
            $this->verifyAndExtract($cms),
        );
    }

    // ==========================================
    // SERVICIOS WEB
    // ==========================================

    #[DataProvider('serviceProvider')]
    public function testSignsDifferentServiceRequests(
        string $service,
    ): void {
        $xml = $this->xml($service);

        $cms = $this->signer()->sign($xml);

        $contents = $this->verifyAndExtract($cms);

        self::assertSame($xml, $contents);

        $request = new \SimpleXMLElement($contents);

        self::assertSame(
            $service,
            (string) $request->service,
        );
    }

    public static function serviceProvider(): array
    {
        return [
            'wsfe' => ['wsfe'],
            'padron a5' => ['ws_sr_padron_a5'],
            'arbccf' => ['arbccf'],
        ];
    }

    // ==========================================
    // CLAVES PRIVADAS CIFRADAS
    // ==========================================

    public function testSignsWithEncryptedPrivateKey(): void
    {
        $xml = $this->xml();

        $cms = $this->signer(
            encrypted: true,
        )->sign($xml);

        self::assertNotSame('', $cms);

        self::assertSame(
            $xml,
            $this->verifyAndExtract($cms),
        );
    }

    public function testEncryptedAndUnencryptedKeysPreserveSameContent(): void
    {
        $xml = $this->xml();

        $normalCms = $this->signer()->sign($xml);

        $encryptedCms = $this->signer(
            encrypted: true,
        )->sign($xml);

        self::assertSame(
            $this->verifyAndExtract($normalCms),
            $this->verifyAndExtract($encryptedCms),
        );
    }

    // ==========================================
    // VALIDACION DE ENTRADA
    // ==========================================

    #[DataProvider('emptyXmlProvider')]
    public function testRejectsEmptyXml(
        string $xml,
    ): void {
        $this->expectException(
            ValidationException::class,
        );

        $this->expectExceptionCode(
            ValidationException::REQUIRED_FIELD,
        );

        $this->signer()->sign($xml);
    }

    public static function emptyXmlProvider(): array
    {
        return [
            'empty' => [''],
            'spaces' => ['   '],
            'tabs' => ["\t\t"],
            'newlines' => ["\n\r"],
            'mixed whitespace' => [" \t\r\n "],
        ];
    }

    // ==========================================
    // INTEGRIDAD DEL CONTENIDO
    // ==========================================

    public function testRejectsTamperedSignedContent(): void
    {
        $xml = $this->xml();

        $cms = $this->signer()->sign($xml);

        $decoded = $this->decodeCms($cms);

        $original = '<service>wsfe</service>';

        $modified = '<service>fake</service>';

        $position = strpos($decoded, $original);

        self::assertNotFalse($position);

        $tampered = substr_replace(
            $decoded,
            $modified,
            $position,
            strlen($original),
        );

        $input = $this->temporaryFile('tampered_');

        try {
            self::assertSame(
                strlen($tampered),
                file_put_contents($input, $tampered),
            );

            $verified = @openssl_cms_verify(
                $input,
                OPENSSL_CMS_BINARY | OPENSSL_CMS_NOVERIFY,
                null,
                [],
                null,
                null,
                null,
                null,
                OPENSSL_ENCODING_DER,
            );

            self::assertFalse($verified);
        } finally {
            if (is_file($input)) {
                unlink($input);
            }
        }
    }

    // ==========================================
    // FIRMAS CONSECUTIVAS
    // ==========================================

    public function testCanSignMultipleRequests(): void
    {
        $signer = $this->signer();

        foreach (
            ['wsfe', 'ws_sr_padron_a5', 'arbccf']
            as $service
        ) {
            $xml = $this->xml($service);

            $cms = $signer->sign($xml);

            self::assertSame(
                $xml,
                $this->verifyAndExtract($cms),
            );
        }
    }

    public function testDifferentXmlProducesDifferentCms(): void
    {
        $signer = $this->signer();

        $first = $signer->sign(
            $this->xml('wsfe'),
        );

        $second = $signer->sign(
            $this->xml('arbccf'),
        );

        self::assertNotSame($first, $second);
    }

    // ==========================================
    // LIMPIEZA DE ARCHIVOS TEMPORALES
    // ==========================================

    private function signerTemporaryFiles(): array
    {
        $directory = sys_get_temp_dir()
            . DIRECTORY_SEPARATOR;

        $files = array_merge(
            glob($directory . 'arca_tra_*') ?: [],
            glob($directory . 'arca_cms_*') ?: [],
        );

        sort($files);

        return $files;
    }

    public function testRemovesTemporaryFilesAfterSigning(): void
    {
        $before = $this->signerTemporaryFiles();

        $this->signer()->sign(
            $this->xml(),
        );

        self::assertSame(
            $before,
            $this->signerTemporaryFiles(),
        );
    }

    public function testDoesNotLeaveTemporaryFilesAfterMultipleSignatures(): void
    {
        $before = $this->signerTemporaryFiles();

        $signer = $this->signer();

        for ($index = 0; $index < 5; $index++) {
            $signer->sign($this->xml());
        }

        self::assertSame(
            $before,
            $this->signerTemporaryFiles(),
        );
    }

    public function testDoesNotCreateTemporaryFilesForEmptyXml(): void
    {
        $before = $this->signerTemporaryFiles();

        try {
            $this->signer()->sign('');

            self::fail(
                'Expected a validation exception.',
            );
        } catch (ValidationException $exception) {
            self::assertSame(
                ValidationException::REQUIRED_FIELD,
                $exception->getCode(),
            );
        }

        self::assertSame(
            $before,
            $this->signerTemporaryFiles(),
        );
    }

    // ==========================================
    // SEGURIDAD
    // ==========================================

    public function testCmsDoesNotExposePrivateKey(): void
    {
        $cms = $this->signer()->sign(
            $this->xml(),
        );

        $decoded = $this->decodeCms($cms);

        self::assertStringNotContainsString(
            '-----BEGIN PRIVATE KEY-----',
            $decoded,
        );

        self::assertStringNotContainsString(
            '-----BEGIN RSA PRIVATE KEY-----',
            $decoded,
        );

        self::assertStringNotContainsString(
            '-----BEGIN ENCRYPTED PRIVATE KEY-----',
            $decoded,
        );
    }

    public function testCmsDoesNotExposePrivateKeyPassword(): void
    {
        $cms = $this->signer(
            encrypted: true,
        )->sign($this->xml());

        self::assertStringNotContainsString(
            self::PASSWORD,
            $this->decodeCms($cms),
        );
    }
}
