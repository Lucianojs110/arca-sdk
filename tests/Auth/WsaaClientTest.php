<?php

declare(strict_types=1);

namespace Webso\Arca\Tests\Auth;

use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use SoapClient;
use SoapFault;
use Webso\Arca\Auth\WsaaClient;
use Webso\Arca\Configuration\ArcaConfig;
use Webso\Arca\Contracts\SoapClientFactoryInterface;
use Webso\Arca\Exceptions\AuthenticationException;
use Webso\Arca\Exceptions\ConnectionException;

final class WsaaClientTest extends TestCase
{
    private static string $directory;

    private static string $certificatePath;

    private static string $privateKeyPath;

    public static function setUpBeforeClass(): void
    {
        self::$directory = sys_get_temp_dir()
            . DIRECTORY_SEPARATOR
            . 'arca-wsaa-tests-'
            . bin2hex(random_bytes(8));

        mkdir(self::$directory, 0700, true);

        self::$certificatePath = self::$directory
            . DIRECTORY_SEPARATOR . 'certificate.crt';

        self::$privateKeyPath = self::$directory
            . DIRECTORY_SEPARATOR . 'private.key';

        $options = [
            'private_key_bits' => 2048,
            'private_key_type' => OPENSSL_KEYTYPE_RSA,
            'digest_alg' => 'sha256',
        ];

        $key = openssl_pkey_new($options);

        if ($key === false) {
            throw new \RuntimeException(
                'Could not generate private key.',
            );
        }

        $csr = openssl_csr_new(
            [
                'commonName' => 'ARCA SDK WSAA Test',
                'organizationName' => 'Webso',
                'countryName' => 'AR',
            ],
            $key,
            $options,
        );

        if ($csr === false) {
            throw new \RuntimeException(
                'Could not generate CSR.',
            );
        }

        $certificate = openssl_csr_sign(
            $csr,
            null,
            $key,
            90,
            $options,
        );

        if (
            $certificate === false
            || !openssl_x509_export_to_file(
                $certificate,
                self::$certificatePath,
            )
            || !openssl_pkey_export_to_file(
                $key,
                self::$privateKeyPath,
                null,
                $options,
            )
        ) {
            throw new \RuntimeException(
                'Could not generate certificate files.',
            );
        }
    }

    public static function tearDownAfterClass(): void
    {
        foreach (
            [
                self::$certificatePath,
                self::$privateKeyPath,
            ] as $path
        ) {
            if (is_file($path)) {
                unlink($path);
            }
        }

        if (is_dir(self::$directory)) {
            rmdir(self::$directory);
        }
    }

    private function config(): ArcaConfig
    {
        return new ArcaConfig(
            cuit: '20123456786',
            certificatePath: self::$certificatePath,
            privateKeyPath: self::$privateKeyPath,
            production: false,
            storagePath: self::$directory,
        );
    }

    private function client(SoapClient $soap): WsaaClient
    {
        $factory = $this->createMock(
            SoapClientFactoryInterface::class,
        );

        $factory->expects(self::once())
            ->method('create')
            ->with(
                'https://wsaahomo.afip.gov.ar/ws/services/LoginCms?WSDL',
                'https://wsaahomo.afip.gov.ar/ws/services/LoginCms',
            )
            ->willReturn($soap);

        return new WsaaClient(
            $this->config(),
            $factory,
        );
    }

    private function responseXml(
        bool $expired = false,
    ): string {
        $now = new DateTimeImmutable('now');

        $generation = $now
            ->modify('-2 hours')
            ->format(DATE_ATOM);

        $expiration = $now
            ->modify($expired ? '-1 hour' : '+10 hours')
            ->format(DATE_ATOM);

        return <<<XML
        <?xml version="1.0" encoding="UTF-8"?>
        <loginTicketResponse version="1.0">
            <header>
                <generationTime>{$generation}</generationTime>
                <expirationTime>{$expiration}</expirationTime>
            </header>
            <credentials>
                <token>test-token</token>
                <sign>test-sign</sign>
            </credentials>
        </loginTicketResponse>
        XML;
    }

    // ==========================================
    // AUTENTICACION CORRECTA
    // ==========================================

    public function testLoginReturnsValidAccessTicket(): void
    {
        $soap = $this->createMock(SoapClient::class);

        $soap->expects(self::once())
            ->method('__soapCall')
            ->with(
                'loginCms',
                self::callback(
                    static function (array $arguments): bool {
                        $cms = $arguments[0]['in0'] ?? null;

                        return is_string($cms)
                            && $cms !== ''
                            && base64_decode($cms, true) !== false;
                    },
                ),
            )
            ->willReturn((object) [
                'loginCmsReturn' => $this->responseXml(),
            ]);

        $ticket = $this->client($soap)->login('wsfe');

        self::assertSame('test-token', $ticket->token());

        self::assertSame('test-sign', $ticket->sign());

        self::assertTrue($ticket->isValid(0));
    }

    // ==========================================
    // RESPUESTAS INVALIDAS
    // ==========================================

    public function testRejectsEmptyResponse(): void
    {
        $soap = $this->createMock(SoapClient::class);

        $soap->method('__soapCall')
            ->willReturn((object) [
                'loginCmsReturn' => '',
            ]);

        $this->expectException(
            AuthenticationException::class,
        );

        $this->expectExceptionCode(
            AuthenticationException::INVALID_RESPONSE,
        );

        $this->client($soap)->login('wsfe');
    }

    public function testRejectsMalformedXml(): void
    {
        $soap = $this->createMock(SoapClient::class);

        $soap->method('__soapCall')
            ->willReturn((object) [
                'loginCmsReturn' => '<invalid',
            ]);

        $this->expectException(
            AuthenticationException::class,
        );

        $this->expectExceptionCode(
            AuthenticationException::INVALID_RESPONSE,
        );

        $this->client($soap)->login('wsfe');
    }

    public function testRejectsExpiredAccessTicket(): void
    {
        $soap = $this->createMock(SoapClient::class);

        $soap->method('__soapCall')
            ->willReturn((object) [
                'loginCmsReturn' => $this->responseXml(true),
            ]);

        $this->expectException(
            AuthenticationException::class,
        );

        $this->expectExceptionCode(
            AuthenticationException::EXPIRED_ACCESS_TICKET,
        );

        $this->client($soap)->login('wsfe');
    }

    // ==========================================
    // ERRORES SOAP
    // ==========================================

    #[DataProvider('soapFaultProvider')]
    public function testHandlesSoapFault(
        string $faultCode,
        string $exceptionClass,
        int $exceptionCode,
    ): void {
        $soap = $this->createMock(SoapClient::class);

        $soap->method('__soapCall')
            ->willThrowException(
                new SoapFault(
                    $faultCode,
                    'Simulated SOAP error.',
                ),
            );

        $this->expectException($exceptionClass);

        $this->expectExceptionCode($exceptionCode);

        $this->client($soap)->login('wsfe');
    }

    public static function soapFaultProvider(): array
    {
        return [
            'connection error' => [
                'HTTP',
                ConnectionException::class,
                ConnectionException::REQUEST_FAILED,
            ],

            'already authenticated' => [
                'coe.alreadyAuthenticated',
                AuthenticationException::class,
                AuthenticationException::ALREADY_AUTHENTICATED,
            ],

            'not authorized' => [
                'coe.notAuthorized',
                AuthenticationException::class,
                AuthenticationException::SERVICE_NOT_AUTHORIZED,
            ],
        ];
    }

    // ==========================================
    // ERROR AL CREAR CLIENTE SOAP
    // ==========================================

    public function testPropagatesFactoryConnectionFailure(): void
    {
        $factory = $this->createMock(
            SoapClientFactoryInterface::class,
        );

        $factory->expects(self::once())
            ->method('create')
            ->willThrowException(
                new ConnectionException(
                    'Could not load WSDL.',
                    ConnectionException::WSDL_LOAD_FAILED,
                ),
            );

        $client = new WsaaClient(
            $this->config(),
            $factory,
        );

        $this->expectException(
            ConnectionException::class,
        );

        $this->expectExceptionCode(
            ConnectionException::WSDL_LOAD_FAILED,
        );

        $client->login('wsfe');
    }
}
