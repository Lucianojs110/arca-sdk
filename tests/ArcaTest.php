<?php

declare(strict_types=1);

namespace Webso\Arca\Tests;

use DateTimeImmutable;
use SoapClient;
use Webso\Arca\Arca;
use Webso\Arca\Auth\AccessTicket;
use Webso\Arca\Auth\CertificateManager;
use Webso\Arca\Auth\TicketManager;
use Webso\Arca\Billing\WsfeClient;
use Webso\Arca\Configuration\ArcaConfig;
use Webso\Arca\Contracts\TicketStorageInterface;
use Webso\Arca\Padron\PadronClient;
use Webso\Arca\Tests\Billing\WsfeTestCase;

final class ArcaTest extends WsfeTestCase
{
    private function config(): ArcaConfig
    {
        $soap = $this->createStub(SoapClient::class);

        [$config] = $this->dependencies($soap);

        return $config;
    }

    public function testInitializesFromConfiguration(): void
    {
        $config = $this->config();

        $arca = new Arca($config);

        self::assertSame(
            $config,
            $arca->config(),
        );

        self::assertSame(
            '20123456786',
            $arca->cuit(),
        );

        self::assertSame(
            'homologation',
            $arca->environment(),
        );

        self::assertTrue(
            $arca->isHomologation(),
        );

        self::assertFalse(
            $arca->isProduction(),
        );
    }

    public function testInitializesFromArray(): void
    {
        $arca = new Arca([
            'cuit' => '20123456786',
            'certificate_path' => 'certificate.crt',
            'private_key_path' => 'private.key',
            'storage_path' => sys_get_temp_dir(),
            'production' => true,
        ]);

        self::assertInstanceOf(
            ArcaConfig::class,
            $arca->config(),
        );

        self::assertSame(
            '20123456786',
            $arca->cuit(),
        );

        self::assertSame(
            'production',
            $arca->environment(),
        );

        self::assertTrue(
            $arca->isProduction(),
        );

        self::assertFalse(
            $arca->isHomologation(),
        );
    }

    public function testInitializesAndReusesModules(): void
    {
        $arca = new Arca($this->config());

        self::assertInstanceOf(
            CertificateManager::class,
            $arca->certificates(),
        );

        self::assertInstanceOf(
            TicketManager::class,
            $arca->tickets(),
        );

        self::assertInstanceOf(
            WsfeClient::class,
            $arca->wsfe(),
        );

        self::assertInstanceOf(
            PadronClient::class,
            $arca->padron(),
        );

        self::assertSame(
            $arca->certificates(),
            $arca->certificates(),
        );

        self::assertSame(
            $arca->tickets(),
            $arca->tickets(),
        );

        self::assertSame(
            $arca->wsfe(),
            $arca->wsfe(),
        );

        self::assertSame(
            $arca->padron(),
            $arca->padron(),
        );
    }

    public function testUsesCustomTicketStorage(): void
    {
        $now = new DateTimeImmutable();

        $ticket = new AccessTicket(
            token: 'test-token',
            sign: 'test-sign',
            generationTime: $now->modify('-5 minutes'),
            expirationTime: $now->modify('+1 hour'),
        );

        $storage = $this->createMock(
            TicketStorageInterface::class,
        );

        $storage->expects(self::exactly(2))
            ->method('get')
            ->willReturn($ticket);

        $storage->expects(self::never())
            ->method('synchronized');

        $storage->expects(self::never())
            ->method('put');

        $arca = new Arca(
            config: $this->config(),
            storage: $storage,
        );

        self::assertTrue(
            $arca->hasValidTicket('wsfe'),
        );

        self::assertSame(
            $ticket,
            $arca->getAccessTicket('wsfe'),
        );
    }

    public function testReturnsSafeDebugInformation(): void
    {
        $arca = new Arca($this->config());

        self::assertSame([
            'cuit' => '20123456786',
            'environment' => 'homologation',
        ], $arca->__debugInfo());
    }
}
