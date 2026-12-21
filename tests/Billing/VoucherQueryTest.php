<?php

declare(strict_types=1);

namespace Webso\Arca\Tests\Billing;

use SoapClient;
use Webso\Arca\Billing\VoucherQuery;
use Webso\Arca\Exceptions\ValidationException;
use Webso\Arca\Exceptions\WebServiceException;

final class VoucherQueryTest extends WsfeTestCase
{
    private function query(
        string $method,
        object $result,
        int $calls = 1,
    ): VoucherQuery {
        $soap = $this->createMock(SoapClient::class);

        $soap->expects(self::exactly($calls))
            ->method('__soapCall')
            ->with($method)
            ->willReturn((object) [
                $method . 'Result' => $result,
            ]);

        return new VoucherQuery(
            $this->connection($soap),
        );
    }

    private function voucher(): array
    {
        return [
            'PtoVta' => 1,
            'CbteTipo' => 6,
            'CbteDesde' => 15,
            'CbteHasta' => 15,
            'CbteFch' => '20261220',
            'Resultado' => 'A',
            'CodAutorizacion' => '76123456789012',
            'EmisionTipo' => 'CAE',
        ];
    }

    public function testReturnsLastVoucher(): void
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
                    'CbteNro' => '15',
                ],
            ]);

        $query = new VoucherQuery(
            $this->connection($soap),
        );

        self::assertSame(
            15,
            $query->getLastVoucher(1, 6),
        );
    }

    public function testReturnsNextVoucherNumber(): void
    {
        $query = $this->query(
            'FECompUltimoAutorizado',
            (object) ['CbteNro' => 0],
        );

        self::assertSame(
            1,
            $query->getNextVoucherNumber(1, 6),
        );
    }

    public function testReturnsExistingVoucher(): void
    {
        $voucher = $this->voucher();

        $soap = $this->createMock(SoapClient::class);

        $soap->expects(self::exactly(2))
            ->method('__soapCall')
            ->with(
                'FECompConsultar',
                [[
                    'Auth' => $this->auth(),
                    'FeCompConsReq' => [
                        'CbteTipo' => 6,
                        'CbteNro' => 15,
                        'PtoVta' => 1,
                    ],
                ]],
            )
            ->willReturn((object) [
                'FECompConsultarResult' => (object) [
                    'ResultGet' => (object) $voucher,
                ],
            ]);

        $query = new VoucherQuery(
            $this->connection($soap),
        );

        self::assertSame(
            $voucher,
            $query->getVoucher(1, 6, 15),
        );

        self::assertTrue(
            $query->voucherExists(1, 6, 15),
        );
    }

    public function testReturnsNullForMissingVoucher(): void
    {
        $query = $this->query(
            'FECompConsultar',
            (object) [
                'Errors' => (object) [
                    'Err' => (object) [
                        'Code' => 602,
                        'Msg' => 'Comprobante inexistente.',
                    ],
                ],
            ],
            2,
        );

        self::assertNull(
            $query->getVoucher(1, 6, 15),
        );

        self::assertFalse(
            $query->voucherExists(1, 6, 15),
        );
    }

    public function testRejectsMismatchedVoucher(): void
    {
        $voucher = $this->voucher();

        $voucher['CbteDesde'] = 16;
        $voucher['CbteHasta'] = 16;

        $query = $this->query(
            'FECompConsultar',
            (object) [
                'ResultGet' => (object) $voucher,
            ],
        );

        $this->expectException(WebServiceException::class);

        $query->getVoucher(1, 6, 15);
    }

    public function testRejectsInvalidLastVoucher(): void
    {
        $query = $this->query(
            'FECompUltimoAutorizado',
            (object) ['CbteNro' => -1],
        );

        $this->expectException(WebServiceException::class);

        $query->getLastVoucher(1, 6);
    }

    public function testRejectsInvalidVoucherNumber(): void
    {
        $soap = $this->createMock(SoapClient::class);

        $soap->expects(self::never())
            ->method('__soapCall');

        $query = new VoucherQuery(
            $this->connection($soap),
        );

        $this->expectException(ValidationException::class);

        $this->expectExceptionCode(
            ValidationException::INVALID_VOUCHER_NUMBER,
        );

        $query->getVoucher(1, 6, 0);
    }
}
