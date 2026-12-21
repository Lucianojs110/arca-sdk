<?php

declare(strict_types=1);

namespace Webso\Arca\Tests\Configuration;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Webso\Arca\Configuration\ArcaConfig;
use Webso\Arca\Configuration\ServiceEndpoints;

final class ServiceEndpointsTest extends TestCase
{
    private function endpoints(
        bool $production = false,
    ): ServiceEndpoints {
        $config = new ArcaConfig(
            cuit: '20123456786',
            certificatePath: 'certificate.crt',
            privateKeyPath: 'private.key',
            production: $production,
            storagePath: 'storage',
        );

        return new ServiceEndpoints($config);
    }

    // ==========================================
    // WSAA
    // ==========================================

    public function testWsaaHomologationEndpoint(): void
    {
        self::assertSame(
            'https://wsaahomo.afip.gov.ar/ws/services/LoginCms',
            $this->endpoints()->wsaa(),
        );
    }

    public function testWsaaProductionEndpoint(): void
    {
        self::assertSame(
            'https://wsaa.afip.gov.ar/ws/services/LoginCms',
            $this->endpoints(true)->wsaa(),
        );
    }

    public function testWsaaHomologationWsdl(): void
    {
        self::assertSame(
            'https://wsaahomo.afip.gov.ar/ws/services/LoginCms?WSDL',
            $this->endpoints()->wsaaWsdl(),
        );
    }

    public function testWsaaProductionWsdl(): void
    {
        self::assertSame(
            'https://wsaa.afip.gov.ar/ws/services/LoginCms?WSDL',
            $this->endpoints(true)->wsaaWsdl(),
        );
    }

    // ==========================================
    // WSFEV1
    // ==========================================

    public function testWsfeHomologationEndpoint(): void
    {
        self::assertSame(
            'https://wswhomo.afip.gov.ar/wsfev1/service.asmx',
            $this->endpoints()->wsfe(),
        );
    }

    public function testWsfeProductionEndpoint(): void
    {
        self::assertSame(
            'https://servicios1.afip.gov.ar/wsfev1/service.asmx',
            $this->endpoints(true)->wsfe(),
        );
    }

    public function testWsfeHomologationWsdl(): void
    {
        self::assertSame(
            'https://wswhomo.afip.gov.ar/wsfev1/service.asmx?WSDL',
            $this->endpoints()->wsfeWsdl(),
        );
    }

    public function testWsfeProductionWsdl(): void
    {
        self::assertSame(
            'https://servicios1.afip.gov.ar/wsfev1/service.asmx?WSDL',
            $this->endpoints(true)->wsfeWsdl(),
        );
    }

    // ==========================================
    // PADRON
    // ==========================================

    public function testPadronHomologationEndpoint(): void
    {
        self::assertSame(
            'https://awshomo.afip.gov.ar/sr-padron/webservices/personaServiceA5',
            $this->endpoints()->padron(),
        );
    }

    public function testPadronProductionEndpoint(): void
    {
        self::assertSame(
            'https://aws.afip.gov.ar/sr-padron/webservices/personaServiceA5',
            $this->endpoints(true)->padron(),
        );
    }

    public function testPadronHomologationWsdl(): void
    {
        self::assertSame(
            'https://awshomo.afip.gov.ar/sr-padron/webservices/personaServiceA5?WSDL',
            $this->endpoints()->padronWsdl(),
        );
    }

    public function testPadronProductionWsdl(): void
    {
        self::assertSame(
            'https://aws.afip.gov.ar/sr-padron/webservices/personaServiceA5?WSDL',
            $this->endpoints(true)->padronWsdl(),
        );
    }

    // ==========================================
    // SEGURIDAD HTTPS
    // ==========================================

    #[DataProvider('environmentProvider')]
    public function testAllEndpointsUseHttps(
        bool $production,
    ): void {
        $endpoints = $this->endpoints($production);

        foreach (
            [
                $endpoints->wsaa(),
                $endpoints->wsaaWsdl(),
                $endpoints->wsfe(),
                $endpoints->wsfeWsdl(),
                $endpoints->padron(),
                $endpoints->padronWsdl(),
            ] as $url
        ) {
            self::assertSame(
                'https',
                parse_url($url, PHP_URL_SCHEME),
            );
        }
    }

    // ==========================================
    // SEPARACION DE ENTORNOS
    // ==========================================

    public function testEnvironmentsUseDifferentEndpoints(): void
    {
        $homologation = $this->endpoints(false);
        $production = $this->endpoints(true);

        self::assertNotSame(
            $homologation->wsaa(),
            $production->wsaa(),
        );

        self::assertNotSame(
            $homologation->wsfe(),
            $production->wsfe(),
        );

        self::assertNotSame(
            $homologation->padron(),
            $production->padron(),
        );
    }

    // ==========================================
    // GENERACION DE WSDL
    // ==========================================

    #[DataProvider('environmentProvider')]
    public function testWsdlUrlsMatchTheirEndpoints(
        bool $production,
    ): void {
        $endpoints = $this->endpoints($production);

        self::assertSame(
            $endpoints->wsaa() . '?WSDL',
            $endpoints->wsaaWsdl(),
        );

        self::assertSame(
            $endpoints->wsfe() . '?WSDL',
            $endpoints->wsfeWsdl(),
        );

        self::assertSame(
            $endpoints->padron() . '?WSDL',
            $endpoints->padronWsdl(),
        );
    }

    public static function environmentProvider(): array
    {
        return [
            'homologation' => [false],
            'production' => [true],
        ];
    }
}
