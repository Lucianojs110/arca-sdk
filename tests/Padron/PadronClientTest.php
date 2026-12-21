<?php

declare(strict_types=1);

namespace Webso\Arca\Tests\Padron;

use SoapClient;
use Webso\Arca\Exceptions\ValidationException;
use Webso\Arca\Exceptions\WebServiceException;
use Webso\Arca\Padron\PadronClient;
use Webso\Arca\Tests\Billing\WsfeTestCase;

final class PadronClientTest extends WsfeTestCase
{
    private const CUIT = '20123456786';

    private function padronClient(
        SoapClient $soap,
    ): PadronClient {
        return new PadronClient(
            ...$this->dependencies($soap),
        );
    }

    private function person(): array
    {
        return [
            'datosGenerales' => [
                'idPersona' => 20123456786,
                'nombre' => 'Juan',
                'apellido' => 'Perez',
                'estadoClave' => 'ACTIVO',
                'domicilioFiscal' => [
                    'direccion' => 'Calle 123',
                    'localidad' => 'San Salvador',
                ],
            ],
        ];
    }

    private function personResponse(
        array $person,
        int $calls = 1,
    ): PadronClient {
        $soap = $this->createMock(SoapClient::class);

        $soap->expects(self::exactly($calls))
            ->method('__soapCall')
            ->with(
                'getPersona_v2',
                [[
                    'token' => 'test-token',
                    'sign' => 'test-sign',
                    'cuitRepresentada' => self::CUIT,
                    'idPersona' => self::CUIT,
                ]],
            )
            ->willReturn((object) [
                'personaReturn' => (object) $person,
            ]);

        return $this->padronClient($soap);
    }

    public function testReturnsServerStatus(): void
    {
        $soap = $this->createMock(SoapClient::class);

        $soap->expects(self::exactly(2))
            ->method('__soapCall')
            ->with('dummy', [[]])
            ->willReturn((object) [
                'return' => (object) [
                    'appserver' => 'OK',
                    'dbserver' => 'OK',
                    'authserver' => 'OK',
                ],
            ]);

        $client = $this->padronClient($soap);

        self::assertSame([
            'app_server' => 'OK',
            'db_server' => 'OK',
            'auth_server' => 'OK',
        ], $client->dummy());

        self::assertTrue(
            $client->isAvailable(),
        );
    }

    public function testReturnsPersonAndFiscalData(): void
    {
        $person = $this->person();

        $client = $this->personResponse(
            $person,
            6,
        );

        self::assertSame(
            $person,
            $client->getPerson('20-12345678-6'),
        );

        self::assertSame(
            $person['datosGenerales'],
            $client->getGeneralData(self::CUIT),
        );

        self::assertSame(
            $person['datosGenerales']['domicilioFiscal'],
            $client->getFiscalAddress(self::CUIT),
        );

        self::assertSame(
            'Perez Juan',
            $client->getName(self::CUIT),
        );

        self::assertSame(
            'ACTIVO',
            $client->getStatus(self::CUIT),
        );

        self::assertTrue(
            $client->isActive(self::CUIT),
        );
    }

    public function testReturnsBusinessName(): void
    {
        $person = $this->person();

        $person['datosGenerales']['razonSocial'] =
            ' Empresa de Prueba SRL ';

        $client = $this->personResponse($person);

        self::assertSame(
            'Empresa de Prueba SRL',
            $client->getName(self::CUIT),
        );
    }

    public function testRejectsInvalidCuit(): void
    {
        $soap = $this->createMock(SoapClient::class);

        $soap->expects(self::never())
            ->method('__soapCall');

        $client = $this->padronClient($soap);

        $this->expectException(
            ValidationException::class,
        );

        $this->expectExceptionCode(
            ValidationException::INVALID_DOCUMENT,
        );

        $client->getPerson('20123456789');
    }

    public function testRejectsMismatchedPerson(): void
    {
        $person = $this->person();

        $person['datosGenerales']['idPersona'] =
            20987654321;

        $client = $this->personResponse($person);

        $this->expectException(
            WebServiceException::class,
        );

        $client->getPerson(self::CUIT);
    }

    public function testHandlesRegistrationError(): void
    {
        $client = $this->personResponse([
            'errorConstancia' => [
                'error' => 'Contribuyente inexistente.',
            ],
        ]);

        $this->expectException(
            WebServiceException::class,
        );

        $client->getPerson(self::CUIT);
    }
}
