<?php

declare(strict_types=1);

namespace Webso\Arca\Tests\Billing;

use SoapClient;
use Webso\Arca\Billing\VoucherParameters;
use Webso\Arca\Exceptions\ValidationException;
use Webso\Arca\Exceptions\WebServiceException;

final class VoucherParametersTest extends WsfeTestCase
{
    public function testReturnsVoucherTypes(): void
    {
        $soap = $this->createMock(SoapClient::class);

        $soap->expects(self::once())
            ->method('__soapCall')
            ->with(
                'FEParamGetTiposCbte',
                [['Auth' => $this->auth()]],
            )
            ->willReturn((object) [
                'FEParamGetTiposCbteResult' => (object) [
                    'ResultGet' => (object) [
                        'CbteTipo' => [
                            (object) [
                                'Id' => 1,
                                'Desc' => 'Factura A',
                            ],
                            (object) [
                                'Id' => 6,
                                'Desc' => 'Factura B',
                            ],
                        ],
                    ],
                ],
            ]);

        $parameters = new VoucherParameters(
            $this->connection($soap),
        );

        self::assertSame([
            ['Id' => 1, 'Desc' => 'Factura A'],
            ['Id' => 6, 'Desc' => 'Factura B'],
        ], $parameters->getVoucherTypes());
    }

    public function testReturnsEmptyPointsOfSale(): void
    {
        $soap = $this->createMock(SoapClient::class);

        $soap->expects(self::once())
            ->method('__soapCall')
            ->willReturn((object) [
                'FEParamGetPtosVentaResult' => (object) [
                    'Errors' => (object) [
                        'Err' => (object) [
                            'Code' => 602,
                            'Msg' => 'Sin resultados.',
                        ],
                    ],
                ],
            ]);

        $parameters = new VoucherParameters(
            $this->connection($soap),
        );

        self::assertSame(
            [],
            $parameters->getPointsOfSale(),
        );
    }

    public function testReturnsReceiverVatConditions(): void
    {
        $soap = $this->createMock(SoapClient::class);

        $soap->expects(self::once())
            ->method('__soapCall')
            ->with(
                'FEParamGetCondicionIvaReceptor',
                [[
                    'Auth' => $this->auth(),
                    'ClaseCmp' => 'B',
                ]],
            )
            ->willReturn((object) [
                'FEParamGetCondicionIvaReceptorResult' => (object) [
                    'ResultGet' => (object) [
                        'CondicionIvaReceptor' => (object) [
                            'Id' => 5,
                            'Desc' => 'Consumidor Final',
                            'Cmp_Clase' => 'B',
                        ],
                    ],
                ],
            ]);

        $parameters = new VoucherParameters(
            $this->connection($soap),
        );

        self::assertSame([
            [
                'Id' => 5,
                'Desc' => 'Consumidor Final',
                'Cmp_Clase' => 'B',
            ],
        ], $parameters->getReceiverVatConditions(' b '));
    }

    public function testReturnsCurrencyQuotation(): void
    {
        $soap = $this->createMock(SoapClient::class);

        $soap->expects(self::once())
            ->method('__soapCall')
            ->with(
                'FEParamGetCotizacion',
                [[
                    'Auth' => $this->auth(),
                    'MonId' => 'DOL',
                ]],
            )
            ->willReturn((object) [
                'FEParamGetCotizacionResult' => (object) [
                    'ResultGet' => (object) [
                        'MonId' => 'DOL',
                        'MonCotiz' => 1500.50,
                        'FchCotiz' => '20261220',
                    ],
                ],
            ]);

        $parameters = new VoucherParameters(
            $this->connection($soap),
        );

        self::assertSame([
            'MonId' => 'DOL',
            'MonCotiz' => 1500.50,
            'FchCotiz' => '20261220',
        ], $parameters->getCurrencyQuotation(' dol '));
    }

    public function testRejectsInvalidCurrency(): void
    {
        $soap = $this->createMock(SoapClient::class);

        $soap->expects(self::never())
            ->method('__soapCall');

        $parameters = new VoucherParameters(
            $this->connection($soap),
        );

        $this->expectException(ValidationException::class);

        $this->expectExceptionCode(
            ValidationException::INVALID_CURRENCY,
        );

        $parameters->getCurrencyQuotation('INVALID');
    }

    public function testRejectsMismatchedCurrency(): void
    {
        $soap = $this->createMock(SoapClient::class);

        $soap->expects(self::once())
            ->method('__soapCall')
            ->willReturn((object) [
                'FEParamGetCotizacionResult' => (object) [
                    'ResultGet' => (object) [
                        'MonId' => 'PES',
                        'MonCotiz' => 1,
                    ],
                ],
            ]);

        $parameters = new VoucherParameters(
            $this->connection($soap),
        );

        $this->expectException(WebServiceException::class);

        $parameters->getCurrencyQuotation('DOL');
    }

    public function testReturnsMaxVouchersPerRequest(): void
    {
        $soap = $this->createMock(SoapClient::class);

        $soap->expects(self::once())
            ->method('__soapCall')
            ->with(
                'FECompTotXRequest',
                [['Auth' => $this->auth()]],
            )
            ->willReturn((object) [
                'FECompTotXRequestResult' => (object) [
                    'RegXReq' => '250',
                ],
            ]);

        $parameters = new VoucherParameters(
            $this->connection($soap),
        );

        self::assertSame(
            250,
            $parameters->getMaxVouchersPerRequest(),
        );
    }
}
