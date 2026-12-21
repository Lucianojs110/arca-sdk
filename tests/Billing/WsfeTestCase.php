<?php

declare(strict_types=1);

namespace Webso\Arca\Tests\Billing;

use DateTimeImmutable;
use FilesystemIterator;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use SoapClient;
use Webso\Arca\Auth\AccessTicket;
use Webso\Arca\Auth\TicketManager;
use Webso\Arca\Billing\WsfeClient;
use Webso\Arca\Billing\WsfeConnection;
use Webso\Arca\Configuration\ArcaConfig;
use Webso\Arca\Contracts\SoapClientFactoryInterface;
use Webso\Arca\Contracts\TicketStorageInterface;
use Webso\Arca\Contracts\WsaaClientInterface;

abstract class WsfeTestCase extends TestCase
{
    private static string $directory;

    public static function setUpBeforeClass(): void
    {
        self::$directory = sys_get_temp_dir()
            . DIRECTORY_SEPARATOR
            . 'arca-wsfe-' . bin2hex(random_bytes(8));

        mkdir(self::$directory, 0700, true);

        $options = [
            'private_key_bits' => 2048,
            'private_key_type' => OPENSSL_KEYTYPE_RSA,
            'digest_alg' => 'sha256',
        ];

        $key = openssl_pkey_new($options);

        if ($key === false) {
            throw new RuntimeException(
                'Could not generate private key.'
            );
        }

        $csr = openssl_csr_new(
            ['commonName' => 'ARCA WSFE Test'],
            $key,
            $options,
        );

        if ($csr === false) {
            throw new RuntimeException(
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
            throw new RuntimeException(
                'Could not generate certificate files.'
            );
        }
    }

    public static function tearDownAfterClass(): void
    {
        if (
            !isset(self::$directory)
            || !is_dir(self::$directory)
        ) {
            return;
        }

        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator(
                self::$directory,
                FilesystemIterator::SKIP_DOTS,
            ),
            RecursiveIteratorIterator::CHILD_FIRST,
        );

        foreach ($iterator as $item) {
            if ($item->isDir() && !$item->isLink()) {
                rmdir($item->getPathname());
            } else {
                unlink($item->getPathname());
            }
        }

        unset($iterator);

        rmdir(self::$directory);
    }

    protected function connection(
        SoapClient $soap,
    ): WsfeConnection {
        return new WsfeConnection(
            ...$this->dependencies($soap),
        );
    }

    protected function client(
        SoapClient $soap,
    ): WsfeClient {
        return new WsfeClient(
            ...$this->dependencies($soap),
        );
    }

    protected function dependencies(
        SoapClient $soap,
    ): array {
        $config = new ArcaConfig(
            cuit: '20123456786',
            certificatePath: self::$directory . '/certificate.crt',
            privateKeyPath: self::$directory . '/private.key',
            production: false,
            storagePath: self::$directory,
        );

        $now = new DateTimeImmutable();

        $ticket = new AccessTicket(
            token: 'test-token',
            sign: 'test-sign',
            generationTime: $now->modify('-5 minutes'),
            expirationTime: $now->modify('+1 hour'),
        );

        $storage = $this->createStub(
            TicketStorageInterface::class,
        );

        $storage->method('get')
            ->willReturn($ticket);

        $wsaa = $this->createMock(
            WsaaClientInterface::class,
        );

        $wsaa->expects(self::never())
            ->method('login');

        $manager = new TicketManager(
            config: $config,
            storage: $storage,
            wsaa: $wsaa,
        );

        $factory = $this->createStub(
            SoapClientFactoryInterface::class,
        );

        $factory->method('create')
            ->willReturn($soap);

        return [$config, $manager, $factory];
    }

    protected function auth(): array
    {
        return [
            'Token' => 'test-token',
            'Sign' => 'test-sign',
            'Cuit' => '20123456786',
        ];
    }
}
