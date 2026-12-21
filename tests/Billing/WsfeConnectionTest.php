<?php

declare(strict_types=1);

namespace Webso\Arca\Tests\Billing;

use SoapClient;
use SoapFault;
use Webso\Arca\Exceptions\ConnectionException;
use Webso\Arca\Exceptions\WebServiceException;

final class WsfeConnectionTest extends WsfeTestCase
{
    public function testExecutesAuthenticatedCall(): void
    {
        $soap = $this->createMock(SoapClient::class);

        $result = (object) [
            'CbteNro' => 15,
        ];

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
                'FECompUltimoAutorizadoResult' => $result,
            ]);

        $connection = $this->connection($soap);

        self::assertSame(
            $result,
            $connection->authenticatedCall(
                method: 'FECompUltimoAutorizado',
                parameters: [
                    'PtoVta' => 1,
                    'CbteTipo' => 6,
                ],
            ),
        );
    }

    public function testHandlesCommunicationFailure(): void
    {
        $soap = $this->createMock(SoapClient::class);

        $soap->expects(self::once())
            ->method('__soapCall')
            ->willThrowException(
                new SoapFault('HTTP', 'Connection timeout'),
            );

        $connection = $this->connection($soap);

        $this->expectException(ConnectionException::class);

        $this->expectExceptionCode(
            ConnectionException::REQUEST_FAILED,
        );

        $connection->call('FEDummy');
    }

    public function testHandlesUncertainAuthorization(): void
    {
        $soap = $this->createMock(SoapClient::class);

        $soap->expects(self::once())
            ->method('__soapCall')
            ->willThrowException(
                new SoapFault('HTTP', 'Connection timeout'),
            );

        $connection = $this->connection($soap);

        $this->expectException(ConnectionException::class);

        $this->expectExceptionCode(
            ConnectionException::UNCERTAIN_RESULT,
        );

        $connection->authenticatedCall('FECAESolicitar');
    }

    public function testRejectsInvalidResponse(): void
    {
        $soap = $this->createMock(SoapClient::class);

        $soap->expects(self::once())
            ->method('__soapCall')
            ->willReturn((object) []);

        $connection = $this->connection($soap);

        $this->expectException(WebServiceException::class);

        $connection->call('FEDummy');
    }

    public function testHandlesArcaErrors(): void
    {
        $soap = $this->createMock(SoapClient::class);

        $soap->expects(self::once())
            ->method('__soapCall')
            ->willReturn((object) [
                'FECompConsultarResult' => (object) [
                    'Errors' => (object) [
                        'Err' => (object) [
                            'Code' => 10000,
                            'Msg' => 'Error de prueba.',
                        ],
                    ],
                ],
            ]);

        $connection = $this->connection($soap);

        $this->expectException(WebServiceException::class);

        $this->expectExceptionMessage('10000');

        $connection->authenticatedCall('FECompConsultar');
    }

    public function testNormalizesSoapErrorsAndEvents(): void
    {
        $soap = $this->createMock(SoapClient::class);

        $soap->expects(self::never())
            ->method('__soapCall');

        $connection = $this->connection($soap);

        $result = (object) [
            'Errors' => (object) [
                'Err' => (object) [
                    'Code' => 602,
                    'Msg' => 'Sin resultados.',
                ],
            ],
            'Events' => (object) [
                'Evt' => [
                    (object) [
                        'Code' => 1,
                        'Msg' => 'Evento de prueba.',
                    ],
                ],
            ],
        ];

        self::assertSame([
            [
                'Code' => 602,
                'Msg' => 'Sin resultados.',
            ],
        ], $connection->errors($result));

        self::assertSame([
            [
                'Code' => 1,
                'Msg' => 'Evento de prueba.',
            ],
        ], $connection->events($result));

        self::assertTrue(
            $connection->hasErrorCode($result, 602),
        );

        self::assertFalse(
            $connection->hasErrorCode($result, 999),
        );

        self::assertSame(
            [],
            $connection->normalizeList(null),
        );
    }
}
