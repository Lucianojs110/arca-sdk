<?php

declare(strict_types=1);

namespace Webso\Arca\Tests\Billing;

use SoapClient;
use Webso\Arca\Billing\VoucherAuthorization;
use Webso\Arca\Billing\VoucherParameters;
use Webso\Arca\Billing\VoucherQr;
use Webso\Arca\Billing\VoucherQuery;
use Webso\Arca\Exceptions\WebServiceException;

final class WsfeClientTest extends WsfeTestCase
{
    public function testInitializesModules(): void
    {
        $soap = $this->createMock(SoapClient::class);

        $soap->expects(self::never())
            ->method('__soapCall');

        $client = $this->client($soap);

        self::assertInstanceOf(
            VoucherParameters::class,
            $client->parameters(),
        );

        self::assertInstanceOf(
            VoucherQuery::class,
            $client->query(),
        );

        self::assertInstanceOf(
            VoucherAuthorization::class,
            $client->authorization(),
        );

        self::assertInstanceOf(
            VoucherQr::class,
            $client->qr(),
        );

        self::assertSame(
            $client->qr(),
            $client->qr(),
        );
    }

    public function testReturnsServerStatus(): void
    {
        $soap = $this->createMock(SoapClient::class);

        $soap->expects(self::exactly(2))
            ->method('__soapCall')
            ->with('FEDummy', [[]])
            ->willReturn((object) [
                'FEDummyResult' => (object) [
                    'AppServer' => 'OK',
                    'DbServer' => 'OK',
                    'AuthServer' => 'OK',
                ],
            ]);

        $client = $this->client($soap);

        self::assertSame([
            'app_server' => 'OK',
            'db_server' => 'OK',
            'auth_server' => 'OK',
        ], $client->dummy());

        self::assertTrue($client->isAvailable());
    }

    public function testDetectsUnavailableServer(): void
    {
        $soap = $this->createMock(SoapClient::class);

        $soap->expects(self::once())
            ->method('__soapCall')
            ->willReturn((object) [
                'FEDummyResult' => (object) [
                    'AppServer' => 'OK',
                    'DbServer' => 'ERROR',
                    'AuthServer' => 'OK',
                ],
            ]);

        self::assertFalse(
            $this->client($soap)->isAvailable(),
        );
    }

    public function testRejectsInvalidServerStatus(): void
    {
        $soap = $this->createMock(SoapClient::class);

        $soap->expects(self::once())
            ->method('__soapCall')
            ->willReturn((object) [
                'FEDummyResult' => (object) [
                    'AppServer' => 'OK',
                    'DbServer' => 'OK',
                ],
            ]);

        $this->expectException(
            WebServiceException::class,
        );

        $this->client($soap)->dummy();
    }

    public function testDelegatesVoucherQuery(): void
    {
        $soap = $this->createMock(SoapClient::class);

        $soap->expects(self::once())
            ->method('__soapCall')
            ->with(
                'FECompUltimoAutorizado',
                [[
                    'Auth' => $this->auth(),
                    'PtoVta' => 1,
                    'CbteTipo' => 6,
                ]],
            )
            ->willReturn((object) [
                'FECompUltimoAutorizadoResult' => (object) [
                    'CbteNro' => 15,
                ],
            ]);

        self::assertSame(
            16,
            $this->client($soap)
                ->getNextVoucherNumber(1, 6),
        );
    }
}
