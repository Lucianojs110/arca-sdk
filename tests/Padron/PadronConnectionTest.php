<?php

declare(strict_types=1);

namespace Webso\Arca\Tests\Padron;

use SoapClient;
use SoapFault;
use Webso\Arca\Exceptions\ConnectionException;
use Webso\Arca\Exceptions\WebServiceException;
use Webso\Arca\Padron\PadronConnection;
use Webso\Arca\Tests\Billing\WsfeTestCase;

final class PadronConnectionTest extends WsfeTestCase
{
    private function padronConnection(
        SoapClient $soap,
    ): PadronConnection {
        return new PadronConnection(
            ...$this->dependencies($soap),
        );
    }

    public function testExecutesAuthenticatedCall(): void
    {
        $soap = $this->createMock(SoapClient::class);

        $response = (object) [
            'personaReturn' => (object) [
                'datosGenerales' => (object) [
                    'idPersona' => 20123456786,
                ],
            ],
        ];

        $soap->expects(self::once())
            ->method('__soapCall')
            ->with(
                'getPersona_v2',
                [[
                    'token' => 'test-token',
                    'sign' => 'test-sign',
                    'cuitRepresentada' => '20123456786',
                    'idPersona' => 20123456786,
                ]],
            )
            ->willReturn($response);

        $connection = $this->padronConnection($soap);

        self::assertSame(
            $response,
            $connection->authenticatedCall(
                method: 'getPersona_v2',
                parameters: [
                    'idPersona' => 20123456786,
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

        $connection = $this->padronConnection($soap);

        $this->expectException(ConnectionException::class);

        $this->expectExceptionCode(
            ConnectionException::REQUEST_FAILED,
        );

        $connection->call('dummy');
    }

    public function testHandlesServiceError(): void
    {
        $soap = $this->createMock(SoapClient::class);

        $soap->expects(self::once())
            ->method('__soapCall')
            ->willThrowException(
                new SoapFault(
                    'Server',
                    'Error de prueba.',
                ),
            );

        $connection = $this->padronConnection($soap);

        $this->expectException(WebServiceException::class);

        $this->expectExceptionMessage(
            'Error de prueba.',
        );

        $connection->authenticatedCall(
            'getPersona_v2',
        );
    }

    public function testRejectsInvalidResponse(): void
    {
        $soap = $this->createMock(SoapClient::class);

        $soap->expects(self::once())
            ->method('__soapCall')
            ->willReturn(null);

        $connection = $this->padronConnection($soap);

        $this->expectException(WebServiceException::class);

        $connection->call('dummy');
    }

    public function testNormalizesSoapData(): void
    {
        $soap = $this->createMock(SoapClient::class);

        $soap->expects(self::never())
            ->method('__soapCall');

        $connection = $this->padronConnection($soap);

        $data = (object) [
            'idPersona' => 20123456786,
            'domicilio' => (object) [
                'localidad' => 'San Salvador',
            ],
        ];

        self::assertSame([
            'idPersona' => 20123456786,
            'domicilio' => [
                'localidad' => 'San Salvador',
            ],
        ], $connection->toArray($data));

        self::assertSame(
            [$data],
            $connection->normalizeList($data),
        );

        self::assertSame(
            [],
            $connection->normalizeList(null),
        );

        self::assertSame(
            [$data],
            $connection->normalizeList([5 => $data]),
        );
    }
}
