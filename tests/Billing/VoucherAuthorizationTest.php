<?php

declare(strict_types=1);

namespace Webso\Arca\Tests\Billing;

use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use SoapClient;
use Webso\Arca\Auth\AccessTicket;
use Webso\Arca\Auth\FileTicketStorage;
use Webso\Arca\Auth\TicketManager;
use Webso\Arca\Billing\VoucherAuthorization;
use Webso\Arca\Billing\WsfeConnection;
use Webso\Arca\Configuration\ArcaConfig;
use Webso\Arca\Contracts\SoapClientFactoryInterface;
use Webso\Arca\Contracts\WsaaClientInterface;
use Webso\Arca\Exceptions\ConnectionException;
use Webso\Arca\Exceptions\ValidationException;

final class VoucherAuthorizationTest extends TestCase
{
    private static string $directory;

    public static function setUpBeforeClass(): void
    {
        self::$directory = sys_get_temp_dir()
            . DIRECTORY_SEPARATOR
            . 'arca-billing-' . bin2hex(random_bytes(8));

        mkdir(self::$directory, 0700, true);

        $options = [
            'private_key_bits' => 2048,
            'private_key_type' => OPENSSL_KEYTYPE_RSA,
            'digest_alg' => 'sha256',
        ];

        $key = openssl_pkey_new($options);

        if ($key === false) {
            throw new \RuntimeException(
                'Could not generate private key.'
            );
        }

        $csr = openssl_csr_new(
            ['commonName' => 'ARCA Billing Test'],
            $key,
            $options,
        );

        if ($csr === false) {
            throw new \RuntimeException(
                'Could not generate CSR.'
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
                self::$directory . '/certificate.crt',
            )
            || !openssl_pkey_export_to_file(
                $key,
                self::$directory . '/private.key',
                null,
                $options,
            )
        ) {
            throw new \RuntimeException(
                'Could not generate certificate files.'
            );
        }
    }

    public static function tearDownAfterClass(): void
    {
        if (!isset(self::$directory)) {
            return;
        }

        self::removeDirectory(self::$directory);
    }

    private static function removeDirectory(
        string $directory,
    ): void {
        if (!is_dir($directory)) {
            return;
        }

        foreach (scandir($directory) ?: [] as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }

            $path = $directory . DIRECTORY_SEPARATOR . $entry;

            if (is_dir($path) && !is_link($path)) {
                self::removeDirectory($path);
            } else {
                unlink($path);
            }
        }

        rmdir($directory);
    }

    private function authorization(
        SoapClient $soap,
    ): VoucherAuthorization {
        $config = new ArcaConfig(
            cuit: '20123456786',
            certificatePath: self::$directory . '/certificate.crt',
            privateKeyPath: self::$directory . '/private.key',
            production: false,
            storagePath: self::$directory,
        );

        $now = new DateTimeImmutable('now');

        $ticket = new AccessTicket(
            token: 'test-token',
            sign: 'test-sign',
            generationTime: $now->modify('-5 minutes'),
            expirationTime: $now->modify('+1 hour'),
        );

        $wsaa = $this->createMock(
            WsaaClientInterface::class,
        );

        $wsaa->method('login')
            ->willReturn($ticket);

        $storage = new FileTicketStorage(
            self::$directory . '/tickets-'
                . bin2hex(random_bytes(8)),
        );

        $ticketManager = new TicketManager(
            config: $config,
            storage: $storage,
            wsaa: $wsaa,
        );

        $factory = $this->createMock(
            SoapClientFactoryInterface::class,
        );

        $factory->method('create')
            ->willReturn($soap);

        return new VoucherAuthorization(
            new WsfeConnection(
                $config,
                $ticketManager,
                $factory,
            ),
        );
    }

    private function voucher(): array
    {
        return [
            'PtoVta' => 1,
            'CbteTipo' => 6,
            'Concepto' => 1,
            'DocTipo' => 99,
            'DocNro' => 0,
            'CbteDesde' => 1,
            'CbteHasta' => 1,
            'CbteFch' => '20261220',
            'ImpTotal' => 1210,
            'ImpTotConc' => 0,
            'ImpNeto' => 1000,
            'ImpOpEx' => 0,
            'ImpTrib' => 0,
            'ImpIVA' => 210,
            'MonId' => 'PES',
            'MonCotiz' => 1,
            'CondicionIVAReceptorId' => 5,
            'Iva' => [
                'AlicIva' => [
                    [
                        'Id' => 5,
                        'BaseImp' => 1000,
                        'Importe' => 210,
                    ],
                ],
            ],
        ];
    }

    private function response(
        bool $approved = true,
        array $overrides = [],
    ): object {
        $result = $approved ? 'A' : 'R';

        $detail = array_replace([
            'Concepto' => 1,
            'DocTipo' => 99,
            'DocNro' => 0,
            'CbteDesde' => 1,
            'CbteHasta' => 1,
            'CbteFch' => '20261220',
            'Resultado' => $result,
            'CAE' => $approved ? '76123456789012' : '',
            'CAEFchVto' => $approved ? '20261230' : '',
        ], $overrides);

        if (!$approved) {
            $detail['Observaciones'] = (object) [
                'Obs' => (object) [
                    'Code' => 10001,
                    'Msg' => 'Comprobante rechazado.',
                ],
            ];
        }

        return (object) [
            'FECAESolicitarResult' => (object) [
                'FeCabResp' => (object) [
                    'PtoVta' => 1,
                    'CbteTipo' => 6,
                    'CantReg' => 1,
                    'Resultado' => $result,
                    'Reproceso' => 'N',
                ],
                'FeDetResp' => (object) [
                    'FECAEDetResponse' => (object) $detail,
                ],
            ],
        ];
    }

    public function testApprovesVoucher(): void
    {
        $data = $this->voucher();

        $detail = $data;

        unset($detail['PtoVta'], $detail['CbteTipo']);

        $soap = $this->createMock(SoapClient::class);

        $soap->expects(self::once())
            ->method('__soapCall')
            ->with(
                'FECAESolicitar',
                [
                    [
                        'Auth' => [
                            'Token' => 'test-token',
                            'Sign' => 'test-sign',
                            'Cuit' => '20123456786',
                        ],
                        'FeCAEReq' => [
                            'FeCabReq' => [
                                'CantReg' => 1,
                                'PtoVta' => 1,
                                'CbteTipo' => 6,
                            ],
                            'FeDetReq' => [
                                'FECAEDetRequest' => [$detail],
                            ],
                        ],
                    ],
                ],
            )
            ->willReturn($this->response());

        $result = $this->authorization($soap)
            ->createVoucher($data);

        self::assertTrue($result['approved']);
        self::assertSame('A', $result['result']);
        self::assertSame('76123456789012', $result['cae']);
        self::assertSame('20261230', $result['cae_expiration']);
        self::assertSame(1, $result['voucher_number']);
    }

    public function testReturnsRejectedVoucher(): void
    {
        $soap = $this->createMock(SoapClient::class);

        $soap->expects(self::once())
            ->method('__soapCall')
            ->willReturn($this->response(false));

        $result = $this->authorization($soap)
            ->createVoucher($this->voucher());

        self::assertFalse($result['approved']);
        self::assertSame('R', $result['result']);
        self::assertNull($result['cae']);
        self::assertNull($result['cae_expiration']);
        self::assertSame(
            10001,
            $result['observations'][0]['Code'],
        );
    }

    public function testRejectsMissingRequiredField(): void
    {
        $data = $this->voucher();

        unset($data['CondicionIVAReceptorId']);

        $soap = $this->createMock(SoapClient::class);

        $soap->expects(self::never())
            ->method('__soapCall');

        $this->expectException(ValidationException::class);

        $this->expectExceptionCode(
            ValidationException::REQUIRED_FIELD,
        );

        $this->authorization($soap)->createVoucher($data);
    }

    public function testRejectsIncorrectTotal(): void
    {
        $data = $this->voucher();

        $data['ImpTotal'] = 1500;

        $soap = $this->createMock(SoapClient::class);

        $soap->expects(self::never())
            ->method('__soapCall');

        $this->expectException(ValidationException::class);

        $this->expectExceptionCode(
            ValidationException::INVALID_AMOUNT,
        );

        $this->authorization($soap)->createVoucher($data);
    }

    public function testRejectsInvalidVoucherDate(): void
    {
        $data = $this->voucher();

        $data['CbteFch'] = '20260230';

        $soap = $this->createMock(SoapClient::class);

        $soap->expects(self::never())
            ->method('__soapCall');

        $this->expectException(ValidationException::class);

        $this->expectExceptionCode(
            ValidationException::INVALID_DATE,
        );

        $this->authorization($soap)->createVoucher($data);
    }

    public function testRequiresDatesForServices(): void
    {
        $data = $this->voucher();

        $data['Concepto'] = 2;

        $soap = $this->createMock(SoapClient::class);

        $soap->expects(self::never())
            ->method('__soapCall');

        $this->expectException(ValidationException::class);

        $this->expectExceptionCode(
            ValidationException::REQUIRED_FIELD,
        );

        $this->authorization($soap)->createVoucher($data);
    }

    public function testRejectsApprovalWithoutCae(): void
    {
        $soap = $this->createMock(SoapClient::class);

        $soap->expects(self::once())
            ->method('__soapCall')
            ->willReturn(
                $this->response(true, ['CAE' => '']),
            );

        $this->expectException(ConnectionException::class);

        $this->expectExceptionCode(
            ConnectionException::UNCERTAIN_RESULT,
        );

        $this->authorization($soap)
            ->createVoucher($this->voucher());
    }

    public function testRejectsMismatchedVoucherNumber(): void
    {
        $soap = $this->createMock(SoapClient::class);

        $soap->expects(self::once())
            ->method('__soapCall')
            ->willReturn(
                $this->response(true, [
                    'CbteDesde' => 2,
                    'CbteHasta' => 2,
                ]),
            );

        $this->expectException(ConnectionException::class);

        $this->expectExceptionCode(
            ConnectionException::UNCERTAIN_RESULT,
        );

        $this->authorization($soap)
            ->createVoucher($this->voucher());
    }
}
