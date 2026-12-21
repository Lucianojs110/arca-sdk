<?php

declare(strict_types=1);

namespace Webso\Arca\Tests\Auth;

use Closure;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Webso\Arca\Auth\AccessTicket;
use Webso\Arca\Auth\CertificateManager;
use Webso\Arca\Auth\FileTicketStorage;
use Webso\Arca\Auth\TicketManager;
use Webso\Arca\Auth\WsaaClient;
use Webso\Arca\Configuration\ArcaConfig;
use Webso\Arca\Contracts\TicketStorageInterface;
use Webso\Arca\Contracts\WsaaClientInterface;
use Webso\Arca\Exceptions\AuthenticationException;
use Webso\Arca\Exceptions\ConnectionException;
use Webso\Arca\Exceptions\StorageException;
use Webso\Arca\Exceptions\ValidationException;

final class TicketManagerTest extends TestCase
{
    private static string $directory;

    private static string $certificatePath;

    private static string $privateKeyPath;

    private static string $secondCertificatePath;

    private static string $secondPrivateKeyPath;

    // ==========================================
    // PREPARAR CERTIFICADOS TEMPORALES
    // ==========================================

    public static function setUpBeforeClass(): void
    {
        self::$directory = sys_get_temp_dir()
            . DIRECTORY_SEPARATOR
            . 'arca-manager-tests-'
            . bin2hex(random_bytes(8));

        if (!mkdir(self::$directory, 0700, true)) {
            throw new \RuntimeException(
                'Could not create temporary directory.',
            );
        }

        self::$certificatePath = self::$directory
            . DIRECTORY_SEPARATOR
            . 'certificate.crt';

        self::$privateKeyPath = self::$directory
            . DIRECTORY_SEPARATOR
            . 'private.key';

        self::$secondCertificatePath = self::$directory
            . DIRECTORY_SEPARATOR
            . 'second-certificate.crt';

        self::$secondPrivateKeyPath = self::$directory
            . DIRECTORY_SEPARATOR
            . 'second-private.key';

        try {
            self::generateCertificate(
                self::$certificatePath,
                self::$privateKeyPath,
                'ARCA SDK Manager Test',
            );

            self::generateCertificate(
                self::$secondCertificatePath,
                self::$secondPrivateKeyPath,
                'ARCA SDK Second Certificate',
            );
        } catch (\Throwable $exception) {
            self::tearDownAfterClass();

            throw $exception;
        }
    }

    private static function generateCertificate(
        string $certificatePath,
        string $privateKeyPath,
        string $commonName,
    ): void {
        $options = [
            'private_key_bits' => 2048,
            'private_key_type' => OPENSSL_KEYTYPE_RSA,
            'digest_alg' => 'sha256',
        ];

        $privateKey = openssl_pkey_new($options);

        if ($privateKey === false) {
            throw new \RuntimeException(
                'Could not generate private key.',
            );
        }

        $csr = openssl_csr_new(
            [
                'commonName' => $commonName,
                'organizationName' => 'Webso',
                'countryName' => 'AR',
            ],
            $privateKey,
            $options,
        );

        if ($csr === false) {
            throw new \RuntimeException(
                'Could not generate CSR.',
            );
        }

        $certificate = openssl_csr_sign(
            $csr,
            null,
            $privateKey,
            90,
            $options,
        );

        if ($certificate === false) {
            throw new \RuntimeException(
                'Could not generate certificate.',
            );
        }

        if (!openssl_x509_export_to_file(
            $certificate,
            $certificatePath,
        )) {
            throw new \RuntimeException(
                'Could not export certificate.',
            );
        }

        if (!openssl_pkey_export_to_file(
            $privateKey,
            $privateKeyPath,
            null,
            $options,
        )) {
            throw new \RuntimeException(
                'Could not export private key.',
            );
        }
    }

    // ==========================================
    // LIMPIAR ENTORNO TEMPORAL
    // ==========================================

    public static function tearDownAfterClass(): void
    {
        if (isset(self::$directory)) {
            self::removeDirectory(self::$directory);
        }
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

            $path = $directory
                . DIRECTORY_SEPARATOR
                . $entry;

            if (is_dir($path) && !is_link($path)) {
                self::removeDirectory($path);
            } else {
                unlink($path);
            }
        }

        rmdir($directory);
    }

    // ==========================================
    // CONFIGURACION DE PRUEBA
    // ==========================================

    private function config(
        bool $production = false,
        bool $secondCertificate = false,
        string $cuit = '20123456786',
    ): ArcaConfig {
        return new ArcaConfig(
            cuit: $cuit,
            certificatePath: $secondCertificate
                ? self::$secondCertificatePath
                : self::$certificatePath,
            privateKeyPath: $secondCertificate
                ? self::$secondPrivateKeyPath
                : self::$privateKeyPath,
            production: $production,
            storagePath: self::$directory,
        );
    }

    private function key(
        ArcaConfig $config,
        string $service = 'wsfe',
    ): string {
        return hash(
            'sha256',
            implode('|', [
                $config->environment(),
                $service,
                (new CertificateManager($config))
                    ->fingerprint(),
            ]),
        );
    }

    // ==========================================
    // GENERAR TICKETS DE PRUEBA
    // ==========================================

    private function ticket(
        string $token = 'test-token',
        int $generationOffset = -300,
        int $expirationOffset = 3600,
    ): AccessTicket {
        $now = new DateTimeImmutable('now');

        return new AccessTicket(
            token: $token,
            sign: 'test-sign',
            generationTime: $now->modify(
                sprintf('%+d seconds', $generationOffset),
            ),
            expirationTime: $now->modify(
                sprintf('%+d seconds', $expirationOffset),
            ),
        );
    }

    private function expiredTicket(): AccessTicket
    {
        return $this->ticket(
            token: 'expired-token',
            generationOffset: -7200,
            expirationOffset: -3600,
        );
    }

    private function futureTicket(): AccessTicket
    {
        return $this->ticket(
            token: 'future-token',
            generationOffset: 3600,
            expirationOffset: 7200,
        );
    }

    private function expiringTicket(): AccessTicket
    {
        return $this->ticket(
            token: 'expiring-token',
            expirationOffset: 120,
        );
    }

    // ==========================================
    // ALMACENAMIENTO SIMULADO
    // ==========================================

    private function memoryStorage(): TicketStorageInterface
    {
        return new class implements TicketStorageInterface {
            private array $tickets = [];

            public function get(
                string $key,
            ): ?AccessTicket {
                return $this->tickets[$key] ?? null;
            }

            public function put(
                string $key,
                AccessTicket $ticket,
            ): void {
                $this->tickets[$key] = $ticket;
            }

            public function delete(string $key): void
            {
                unset($this->tickets[$key]);
            }

            public function synchronized(
                string $key,
                Closure $callback,
            ): AccessTicket {
                return $callback();
            }
        };
    }

    // ==========================================
    // CONTRATO DE AUTENTICACION
    // ==========================================

    public function testWsaaImplementsInterface(): void
    {
        self::assertInstanceOf(
            WsaaClientInterface::class,
            new WsaaClient($this->config()),
        );
    }

    // ==========================================
    // VALIDACION DE CONFIGURACION
    // ==========================================

    public function testRejectsNegativeExpirationMargin(): void
    {
        $this->expectException(
            ValidationException::class,
        );

        $this->expectExceptionCode(
            ValidationException::INVALID_CONFIGURATION,
        );

        new TicketManager(
            config: $this->config(),
            storage: $this->memoryStorage(),
            wsaa: $this->createMock(
                WsaaClientInterface::class,
            ),
            expirationMargin: -1,
        );
    }

    public function testAcceptsZeroExpirationMargin(): void
    {
        $manager = new TicketManager(
            config: $this->config(),
            storage: $this->memoryStorage(),
            wsaa: $this->createMock(
                WsaaClientInterface::class,
            ),
            expirationMargin: 0,
        );

        self::assertInstanceOf(
            TicketManager::class,
            $manager,
        );
    }

    // ==========================================
    // REUTILIZACION DE TICKETS
    // ==========================================

    public function testReusesValidCachedTicket(): void
    {
        $config = $this->config();

        $ticket = $this->ticket();

        $storage = $this->memoryStorage();

        $storage->put(
            $this->key($config),
            $ticket,
        );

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

        self::assertSame(
            $ticket,
            $manager->getTicket('wsfe'),
        );
    }

    public function testValidCachedTicketDoesNotAcquireLock(): void
    {
        $config = $this->config();

        $ticket = $this->ticket();

        $storage = $this->createMock(
            TicketStorageInterface::class,
        );

        $storage->expects(self::once())
            ->method('get')
            ->with($this->key($config))
            ->willReturn($ticket);

        $storage->expects(self::never())
            ->method('synchronized');

        $storage->expects(self::never())
            ->method('put');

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

        self::assertSame(
            $ticket,
            $manager->getTicket('wsfe'),
        );
    }

    // ==========================================
    // SOLICITAR NUEVO TICKET
    // ==========================================

    public function testRequestsTicketWhenCacheIsEmpty(): void
    {
        $config = $this->config();

        $storage = $this->memoryStorage();

        $ticket = $this->ticket();

        $wsaa = $this->createMock(
            WsaaClientInterface::class,
        );

        $wsaa->expects(self::once())
            ->method('login')
            ->with('wsfe')
            ->willReturn($ticket);

        $manager = new TicketManager(
            config: $config,
            storage: $storage,
            wsaa: $wsaa,
        );

        self::assertSame(
            $ticket,
            $manager->getTicket('wsfe'),
        );

        self::assertSame(
            $ticket,
            $storage->get($this->key($config)),
        );
    }

    public function testRequestsOnlyOneTicketForRepeatedCalls(): void
    {
        $ticket = $this->ticket();

        $wsaa = $this->createMock(
            WsaaClientInterface::class,
        );

        $wsaa->expects(self::once())
            ->method('login')
            ->with('wsfe')
            ->willReturn($ticket);

        $manager = new TicketManager(
            config: $this->config(),
            storage: $this->memoryStorage(),
            wsaa: $wsaa,
        );

        for ($index = 0; $index < 5; $index++) {
            self::assertSame(
                $ticket,
                $manager->getTicket('wsfe'),
            );
        }
    }

    // ==========================================
    // RENOVACION AUTOMATICA
    // ==========================================

    public function testRenewsExpiredTicket(): void
    {
        $config = $this->config();

        $storage = $this->memoryStorage();

        $key = $this->key($config);

        $storage->put(
            $key,
            $this->expiredTicket(),
        );

        $newTicket = $this->ticket('new-token');

        $wsaa = $this->createMock(
            WsaaClientInterface::class,
        );

        $wsaa->expects(self::once())
            ->method('login')
            ->with('wsfe')
            ->willReturn($newTicket);

        $manager = new TicketManager(
            config: $config,
            storage: $storage,
            wsaa: $wsaa,
        );

        self::assertSame(
            $newTicket,
            $manager->getTicket('wsfe'),
        );

        self::assertSame(
            $newTicket,
            $storage->get($key),
        );
    }

    public function testRenewsTicketThatIsNotYetValid(): void
    {
        $config = $this->config();

        $storage = $this->memoryStorage();

        $storage->put(
            $this->key($config),
            $this->futureTicket(),
        );

        $newTicket = $this->ticket('new-token');

        $wsaa = $this->createMock(
            WsaaClientInterface::class,
        );

        $wsaa->expects(self::once())
            ->method('login')
            ->willReturn($newTicket);

        $manager = new TicketManager(
            config: $config,
            storage: $storage,
            wsaa: $wsaa,
        );

        self::assertSame(
            $newTicket,
            $manager->getTicket('wsfe'),
        );
    }

    public function testRenewsTicketWithinExpirationMargin(): void
    {
        $config = $this->config();

        $storage = $this->memoryStorage();

        $storage->put(
            $this->key($config),
            $this->expiringTicket(),
        );

        $newTicket = $this->ticket('renewed-token');

        $wsaa = $this->createMock(
            WsaaClientInterface::class,
        );

        $wsaa->expects(self::once())
            ->method('login')
            ->willReturn($newTicket);

        $manager = new TicketManager(
            config: $config,
            storage: $storage,
            wsaa: $wsaa,
            expirationMargin: 300,
        );

        self::assertSame(
            $newTicket,
            $manager->getTicket('wsfe'),
        );

        self::assertSame(
            $newTicket,
            $storage->get($this->key($config)),
        );
    }

    public function testZeroMarginReusesExpiringTicket(): void
    {
        $config = $this->config();

        $storage = $this->memoryStorage();

        $ticket = $this->expiringTicket();

        $storage->put(
            $this->key($config),
            $ticket,
        );

        $wsaa = $this->createMock(
            WsaaClientInterface::class,
        );

        $wsaa->expects(self::never())
            ->method('login');

        $manager = new TicketManager(
            config: $config,
            storage: $storage,
            wsaa: $wsaa,
            expirationMargin: 0,
        );

        self::assertSame(
            $ticket,
            $manager->getTicket('wsfe'),
        );
    }

    // ==========================================
    // BLOQUEO Y DOBLE COMPROBACION
    // ==========================================

    public function testChecksCacheAgainAfterAcquiringLock(): void
    {
        $config = $this->config();

        $key = $this->key($config);

        $ticket = $this->ticket();

        $storage = $this->createMock(
            TicketStorageInterface::class,
        );

        $storage->expects(self::exactly(2))
            ->method('get')
            ->with($key)
            ->willReturnOnConsecutiveCalls(
                null,
                $ticket,
            );

        $storage->expects(self::once())
            ->method('synchronized')
            ->with(
                $key,
                self::isInstanceOf(Closure::class),
            )
            ->willReturnCallback(
                static function (
                    string $key,
                    Closure $callback,
                ): AccessTicket {
                    return $callback();
                },
            );

        $storage->expects(self::never())
            ->method('put');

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

        self::assertSame(
            $ticket,
            $manager->getTicket('wsfe'),
        );
    }

    public function testStoresNewTicketInsideExclusiveLock(): void
    {
        $config = $this->config();

        $key = $this->key($config);

        $ticket = $this->ticket();

        $locked = false;

        $storage = $this->createMock(
            TicketStorageInterface::class,
        );

        $storage->expects(self::exactly(2))
            ->method('get')
            ->with($key)
            ->willReturn(null);

        $storage->expects(self::once())
            ->method('synchronized')
            ->with(
                $key,
                self::isInstanceOf(Closure::class),
            )
            ->willReturnCallback(
                function (
                    string $key,
                    Closure $callback,
                ) use (&$locked): AccessTicket {
                    $locked = true;

                    try {
                        return $callback();
                    } finally {
                        $locked = false;
                    }
                },
            );

        $storage->expects(self::once())
            ->method('put')
            ->with($key, $ticket)
            ->willReturnCallback(
                function () use (&$locked): void {
                    self::assertTrue($locked);
                },
            );

        $wsaa = $this->createMock(
            WsaaClientInterface::class,
        );

        $wsaa->expects(self::once())
            ->method('login')
            ->with('wsfe')
            ->willReturnCallback(
                function () use (
                    &$locked,
                    $ticket,
                ): AccessTicket {
                    self::assertTrue($locked);

                    return $ticket;
                },
            );

        $manager = new TicketManager(
            config: $config,
            storage: $storage,
            wsaa: $wsaa,
        );

        self::assertSame(
            $ticket,
            $manager->getTicket('wsfe'),
        );

        self::assertFalse($locked);
    }

    // ==========================================
    // CONSULTAR TICKETS ALMACENADOS
    // ==========================================

    public function testGetCachedTicketReturnsNullWhenMissing(): void
    {
        $wsaa = $this->createMock(
            WsaaClientInterface::class,
        );

        $wsaa->expects(self::never())
            ->method('login');

        $manager = new TicketManager(
            config: $this->config(),
            storage: $this->memoryStorage(),
            wsaa: $wsaa,
        );

        self::assertNull(
            $manager->getCachedTicket('wsfe'),
        );
    }

    public function testGetCachedTicketReturnsExpiredTicket(): void
    {
        $config = $this->config();

        $storage = $this->memoryStorage();

        $ticket = $this->expiredTicket();

        $storage->put(
            $this->key($config),
            $ticket,
        );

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

        self::assertSame(
            $ticket,
            $manager->getCachedTicket('wsfe'),
        );
    }

    // ==========================================
    // ESTADO Y NECESIDAD DE RENOVACION
    // ==========================================

    #[DataProvider('ticketStatusProvider')]
    public function testTicketStatus(
        ?int $generationOffset,
        ?int $expirationOffset,
        bool $expectedValid,
        bool $expectedRenewal,
    ): void {
        $config = $this->config();

        $storage = $this->memoryStorage();

        if (
            $generationOffset !== null
            && $expirationOffset !== null
        ) {
            $storage->put(
                $this->key($config),
                $this->ticket(
                    generationOffset: $generationOffset,
                    expirationOffset: $expirationOffset,
                ),
            );
        }

        $wsaa = $this->createMock(
            WsaaClientInterface::class,
        );

        $wsaa->expects(self::never())
            ->method('login');

        $manager = new TicketManager(
            config: $config,
            storage: $storage,
            wsaa: $wsaa,
            expirationMargin: 300,
        );

        self::assertSame(
            $expectedValid,
            $manager->hasValidTicket('wsfe'),
        );

        self::assertSame(
            $expectedRenewal,
            $manager->needsRenewal('wsfe'),
        );
    }

    public static function ticketStatusProvider(): array
    {
        return [
            'missing' => [
                null,
                null,
                false,
                true,
            ],
            'valid' => [
                -300,
                3600,
                true,
                false,
            ],
            'expiring soon' => [
                -300,
                120,
                true,
                true,
            ],
            'expired' => [
                -7200,
                -3600,
                false,
                true,
            ],
            'future' => [
                3600,
                7200,
                false,
                true,
            ],
        ];
    }

    // ==========================================
    // VALIDAR RESPUESTAS DE WSAA
    // ==========================================

    public function testRejectsExpiredTicketReturnedByWsaa(): void
    {
        $config = $this->config();

        $storage = $this->memoryStorage();

        $wsaa = $this->createMock(
            WsaaClientInterface::class,
        );

        $wsaa->expects(self::once())
            ->method('login')
            ->willReturn($this->expiredTicket());

        $manager = new TicketManager(
            config: $config,
            storage: $storage,
            wsaa: $wsaa,
        );

        try {
            $manager->getTicket('wsfe');

            self::fail(
                'Expected authentication exception.',
            );
        } catch (AuthenticationException $exception) {
            self::assertSame(
                AuthenticationException::EXPIRED_ACCESS_TICKET,
                $exception->getCode(),
            );
        }

        self::assertNull(
            $storage->get($this->key($config)),
        );
    }

    public function testRejectsFutureTicketReturnedByWsaa(): void
    {
        $config = $this->config();

        $storage = $this->memoryStorage();

        $wsaa = $this->createMock(
            WsaaClientInterface::class,
        );

        $wsaa->expects(self::once())
            ->method('login')
            ->willReturn($this->futureTicket());

        $manager = new TicketManager(
            config: $config,
            storage: $storage,
            wsaa: $wsaa,
        );

        try {
            $manager->getTicket('wsfe');

            self::fail(
                'Expected authentication exception.',
            );
        } catch (AuthenticationException $exception) {
            self::assertSame(
                AuthenticationException::INVALID_ACCESS_TICKET,
                $exception->getCode(),
            );
        }

        self::assertNull(
            $storage->get($this->key($config)),
        );
    }

    public function testAcceptsNewTicketWithinExpirationMargin(): void
    {
        $ticket = $this->expiringTicket();

        $wsaa = $this->createMock(
            WsaaClientInterface::class,
        );

        $wsaa->expects(self::once())
            ->method('login')
            ->willReturn($ticket);

        $manager = new TicketManager(
            config: $this->config(),
            storage: $this->memoryStorage(),
            wsaa: $wsaa,
            expirationMargin: 300,
        );

        self::assertSame(
            $ticket,
            $manager->getTicket('wsfe'),
        );

        self::assertTrue(
            $manager->hasValidTicket('wsfe'),
        );

        self::assertTrue(
            $manager->needsRenewal('wsfe'),
        );
    }

    // ==========================================
    // FALLBACK ANTE ERRORES DE WSAA
    // ==========================================

    #[DataProvider('fallbackExceptionProvider')]
    public function testUsesValidFallbackTicket(
        AuthenticationException|ConnectionException $exception,
    ): void {
        $config = $this->config();

        $storage = $this->memoryStorage();

        $ticket = $this->expiringTicket();

        $key = $this->key($config);

        $storage->put($key, $ticket);

        $wsaa = $this->createMock(
            WsaaClientInterface::class,
        );

        $wsaa->expects(self::once())
            ->method('login')
            ->willThrowException($exception);

        $manager = new TicketManager(
            config: $config,
            storage: $storage,
            wsaa: $wsaa,
            expirationMargin: 300,
        );

        self::assertSame(
            $ticket,
            $manager->getTicket('wsfe'),
        );

        self::assertSame(
            $ticket,
            $storage->get($key),
        );
    }

    public static function fallbackExceptionProvider(): array
    {
        return [
            'connection failed' => [
                new ConnectionException(
                    'Connection failed.',
                    ConnectionException::REQUEST_FAILED,
                ),
            ],
            'soap client failed' => [
                new ConnectionException(
                    'SOAP client failed.',
                    ConnectionException::SOAP_CLIENT_FAILED,
                ),
            ],
            'already authenticated' => [
                new AuthenticationException(
                    'Already authenticated.',
                    AuthenticationException::ALREADY_AUTHENTICATED,
                ),
            ],
        ];
    }

    #[DataProvider('fallbackExceptionProvider')]
    public function testCannotFallbackWithoutCachedTicket(
        AuthenticationException|ConnectionException $exception,
    ): void {
        $wsaa = $this->createMock(
            WsaaClientInterface::class,
        );

        $wsaa->expects(self::once())
            ->method('login')
            ->willThrowException($exception);

        $manager = new TicketManager(
            config: $this->config(),
            storage: $this->memoryStorage(),
            wsaa: $wsaa,
            expirationMargin: 300,
        );

        $this->expectException(
            $exception::class,
        );

        $this->expectExceptionCode(
            $exception->getCode(),
        );

        $manager->getTicket('wsfe');
    }

    #[DataProvider('fallbackExceptionProvider')]
    public function testCannotFallbackToExpiredTicket(
        AuthenticationException|ConnectionException $exception,
    ): void {
        $config = $this->config();

        $storage = $this->memoryStorage();

        $storage->put(
            $this->key($config),
            $this->expiredTicket(),
        );

        $wsaa = $this->createMock(
            WsaaClientInterface::class,
        );

        $wsaa->expects(self::once())
            ->method('login')
            ->willThrowException($exception);

        $manager = new TicketManager(
            config: $config,
            storage: $storage,
            wsaa: $wsaa,
            expirationMargin: 300,
        );

        $this->expectException(
            $exception::class,
        );

        $this->expectExceptionCode(
            $exception->getCode(),
        );

        $manager->getTicket('wsfe');
    }

    #[DataProvider('fallbackExceptionProvider')]
    public function testCannotFallbackToFutureTicket(
        AuthenticationException|ConnectionException $exception,
    ): void {
        $config = $this->config();

        $storage = $this->memoryStorage();

        $storage->put(
            $this->key($config),
            $this->futureTicket(),
        );

        $wsaa = $this->createMock(
            WsaaClientInterface::class,
        );

        $wsaa->expects(self::once())
            ->method('login')
            ->willThrowException($exception);

        $manager = new TicketManager(
            config: $config,
            storage: $storage,
            wsaa: $wsaa,
            expirationMargin: 300,
        );

        $this->expectException(
            $exception::class,
        );

        $this->expectExceptionCode(
            $exception->getCode(),
        );

        $manager->getTicket('wsfe');
    }

    // ==========================================
    // ERRORES SIN FALLBACK
    // ==========================================

    #[DataProvider('authenticationErrorProvider')]
    public function testDoesNotFallbackForOtherAuthenticationErrors(
        int $code,
    ): void {
        $config = $this->config();

        $storage = $this->memoryStorage();

        $ticket = $this->expiringTicket();

        $key = $this->key($config);

        $storage->put($key, $ticket);

        $wsaa = $this->createMock(
            WsaaClientInterface::class,
        );

        $wsaa->expects(self::once())
            ->method('login')
            ->willThrowException(
                new AuthenticationException(
                    'Authentication failed.',
                    $code,
                ),
            );

        $manager = new TicketManager(
            config: $config,
            storage: $storage,
            wsaa: $wsaa,
            expirationMargin: 300,
        );

        try {
            $manager->getTicket('wsfe');

            self::fail(
                'Expected authentication exception.',
            );
        } catch (AuthenticationException $exception) {
            self::assertSame(
                $code,
                $exception->getCode(),
            );
        }

        self::assertSame(
            $ticket,
            $storage->get($key),
        );
    }

    public static function authenticationErrorProvider(): array
    {
        return [
            'not authorized' => [
                AuthenticationException::SERVICE_NOT_AUTHORIZED,
            ],
            'login failed' => [
                AuthenticationException::LOGIN_FAILED,
            ],
            'invalid response' => [
                AuthenticationException::INVALID_RESPONSE,
            ],
            'invalid ticket' => [
                AuthenticationException::INVALID_ACCESS_TICKET,
            ],
            'expired ticket' => [
                AuthenticationException::EXPIRED_ACCESS_TICKET,
            ],
            'cms signing failed' => [
                AuthenticationException::CMS_SIGNING_FAILED,
            ],
        ];
    }

    // ==========================================
    // AISLAMIENTO POR SERVICIO
    // ==========================================

    public function testDifferentServicesUseDifferentTickets(): void
    {
        $storage = $this->memoryStorage();

        $wsfeTicket = $this->ticket('wsfe-token');

        $padronTicket = $this->ticket('padron-token');

        $wsaa = $this->createMock(
            WsaaClientInterface::class,
        );

        $wsaa->expects(self::exactly(2))
            ->method('login')
            ->willReturnMap([
                ['wsfe', $wsfeTicket],
                ['ws_sr_padron_a5', $padronTicket],
            ]);

        $manager = new TicketManager(
            config: $this->config(),
            storage: $storage,
            wsaa: $wsaa,
        );

        self::assertSame(
            $wsfeTicket,
            $manager->getTicket('wsfe'),
        );

        self::assertSame(
            $padronTicket,
            $manager->getTicket('ws_sr_padron_a5'),
        );

        self::assertSame(
            $wsfeTicket,
            $manager->getTicket('wsfe'),
        );

        self::assertSame(
            $padronTicket,
            $manager->getTicket('ws_sr_padron_a5'),
        );
    }

    // ==========================================
    // AISLAMIENTO POR AMBIENTE
    // ==========================================

    public function testProductionAndHomologationAreIsolated(): void
    {
        $storage = $this->memoryStorage();

        $homologationTicket = $this->ticket(
            'homologation-token',
        );

        $productionTicket = $this->ticket(
            'production-token',
        );

        $homologationWsaa = $this->createMock(
            WsaaClientInterface::class,
        );

        $homologationWsaa->expects(self::once())
            ->method('login')
            ->willReturn($homologationTicket);

        $productionWsaa = $this->createMock(
            WsaaClientInterface::class,
        );

        $productionWsaa->expects(self::once())
            ->method('login')
            ->willReturn($productionTicket);

        $homologation = new TicketManager(
            config: $this->config(),
            storage: $storage,
            wsaa: $homologationWsaa,
        );

        $production = new TicketManager(
            config: $this->config(production: true),
            storage: $storage,
            wsaa: $productionWsaa,
        );

        self::assertSame(
            $homologationTicket,
            $homologation->getTicket('wsfe'),
        );

        self::assertNull(
            $production->getCachedTicket('wsfe'),
        );

        self::assertSame(
            $productionTicket,
            $production->getTicket('wsfe'),
        );

        self::assertSame(
            $homologationTicket,
            $homologation->getCachedTicket('wsfe'),
        );
    }

    // ==========================================
    // AISLAMIENTO POR CERTIFICADO
    // ==========================================

    public function testDifferentCertificatesUseDifferentTickets(): void
    {
        $storage = $this->memoryStorage();

        $firstTicket = $this->ticket('first-token');

        $secondTicket = $this->ticket('second-token');

        $firstWsaa = $this->createMock(
            WsaaClientInterface::class,
        );

        $firstWsaa->expects(self::once())
            ->method('login')
            ->willReturn($firstTicket);

        $secondWsaa = $this->createMock(
            WsaaClientInterface::class,
        );

        $secondWsaa->expects(self::once())
            ->method('login')
            ->willReturn($secondTicket);

        $firstManager = new TicketManager(
            config: $this->config(),
            storage: $storage,
            wsaa: $firstWsaa,
        );

        $secondManager = new TicketManager(
            config: $this->config(
                secondCertificate: true,
            ),
            storage: $storage,
            wsaa: $secondWsaa,
        );

        self::assertSame(
            $firstTicket,
            $firstManager->getTicket('wsfe'),
        );

        self::assertNull(
            $secondManager->getCachedTicket('wsfe'),
        );

        self::assertSame(
            $secondTicket,
            $secondManager->getTicket('wsfe'),
        );

        self::assertSame(
            $firstTicket,
            $firstManager->getCachedTicket('wsfe'),
        );
    }

    // ==========================================
    // MULTIPLES CUIT CON MISMO CERTIFICADO
    // ==========================================

    public function testSameCertificateCanReuseTicketAcrossCuits(): void
    {
        $storage = $this->memoryStorage();

        $ticket = $this->ticket();

        $wsaa = $this->createMock(
            WsaaClientInterface::class,
        );

        $wsaa->expects(self::once())
            ->method('login')
            ->with('wsfe')
            ->willReturn($ticket);

        $firstManager = new TicketManager(
            config: $this->config(
                cuit: '20123456786',
            ),
            storage: $storage,
            wsaa: $wsaa,
        );

        $secondManager = new TicketManager(
            config: $this->config(
                cuit: '20987654321',
            ),
            storage: $storage,
            wsaa: $wsaa,
        );

        self::assertSame(
            $ticket,
            $firstManager->getTicket('wsfe'),
        );

        self::assertSame(
            $ticket,
            $secondManager->getTicket('wsfe'),
        );
    }

    // ==========================================
    // NORMALIZACION DE SERVICIOS
    // ==========================================

    public function testTrimsServiceBeforeAuthentication(): void
    {
        $ticket = $this->ticket();

        $wsaa = $this->createMock(
            WsaaClientInterface::class,
        );

        $wsaa->expects(self::once())
            ->method('login')
            ->with('wsfe')
            ->willReturn($ticket);

        $manager = new TicketManager(
            config: $this->config(),
            storage: $this->memoryStorage(),
            wsaa: $wsaa,
        );

        self::assertSame(
            $ticket,
            $manager->getTicket(" \twsfe\n"),
        );

        self::assertSame(
            $ticket,
            $manager->getTicket('wsfe'),
        );
    }

    public function testServiceNamesPreserveCase(): void
    {
        $firstTicket = $this->ticket('lowercase');

        $secondTicket = $this->ticket('uppercase');

        $wsaa = $this->createMock(
            WsaaClientInterface::class,
        );

        $wsaa->expects(self::exactly(2))
            ->method('login')
            ->willReturnMap([
                ['wsfe', $firstTicket],
                ['WSFE', $secondTicket],
            ]);

        $manager = new TicketManager(
            config: $this->config(),
            storage: $this->memoryStorage(),
            wsaa: $wsaa,
        );

        self::assertSame(
            $firstTicket,
            $manager->getTicket('wsfe'),
        );

        self::assertSame(
            $secondTicket,
            $manager->getTicket('WSFE'),
        );
    }

    // ==========================================
    // VALIDACION DE SERVICIOS
    // ==========================================

    #[DataProvider('invalidServiceProvider')]
    public function testRejectsInvalidService(
        string $service,
        string $method,
    ): void {
        $storage = $this->createMock(
            TicketStorageInterface::class,
        );

        $storage->expects(self::never())
            ->method('get');

        $storage->expects(self::never())
            ->method('synchronized');

        $wsaa = $this->createMock(
            WsaaClientInterface::class,
        );

        $wsaa->expects(self::never())
            ->method('login');

        $manager = new TicketManager(
            config: $this->config(),
            storage: $storage,
            wsaa: $wsaa,
        );

        $this->expectException(
            AuthenticationException::class,
        );

        $this->expectExceptionCode(
            AuthenticationException::INVALID_SERVICE,
        );

        $manager->{$method}($service);
    }

    public static function invalidServiceProvider(): array
    {
        $services = [
            'empty' => '',
            'whitespace' => '   ',
            'too short' => 'ab',
            'too long' => str_repeat('a', 33),
            'starts with number' => '1wsfe',
            'starts with underscore' => '_wsfe',
            'contains spaces' => 'ws fe',
            'contains dot' => 'ws.fe',
            'contains slash' => 'ws/fe',
            'path traversal' => '../wsfe',
            'contains unicode' => 'servício',
            'contains null byte' => "ws\0fe",
        ];

        $methods = [
            'getTicket',
            'getCachedTicket',
            'hasValidTicket',
            'needsRenewal',
        ];

        $cases = [];

        foreach ($methods as $method) {
            foreach ($services as $name => $service) {
                $cases[$method . ' ' . $name] = [
                    $service,
                    $method,
                ];
            }
        }

        return $cases;
    }

    // ==========================================
    // ERRORES DE ALMACENAMIENTO
    // ==========================================

    public function testPropagatesStorageReadFailure(): void
    {
        $storage = $this->createMock(
            TicketStorageInterface::class,
        );

        $storage->expects(self::once())
            ->method('get')
            ->willThrowException(
                new StorageException(
                    'Read failed.',
                    StorageException::READ_FAILED,
                ),
            );

        $wsaa = $this->createMock(
            WsaaClientInterface::class,
        );

        $wsaa->expects(self::never())
            ->method('login');

        $manager = new TicketManager(
            config: $this->config(),
            storage: $storage,
            wsaa: $wsaa,
        );

        $this->expectException(
            StorageException::class,
        );

        $this->expectExceptionCode(
            StorageException::READ_FAILED,
        );

        $manager->getTicket('wsfe');
    }

    public function testPropagatesStorageLockFailure(): void
    {
        $storage = $this->createMock(
            TicketStorageInterface::class,
        );

        $storage->expects(self::once())
            ->method('get')
            ->willReturn(null);

        $storage->expects(self::once())
            ->method('synchronized')
            ->willThrowException(
                new StorageException(
                    'Lock failed.',
                    StorageException::LOCK_FAILED,
                ),
            );

        $wsaa = $this->createMock(
            WsaaClientInterface::class,
        );

        $wsaa->expects(self::never())
            ->method('login');

        $manager = new TicketManager(
            config: $this->config(),
            storage: $storage,
            wsaa: $wsaa,
        );

        $this->expectException(
            StorageException::class,
        );

        $this->expectExceptionCode(
            StorageException::LOCK_FAILED,
        );

        $manager->getTicket('wsfe');
    }

    public function testPropagatesStorageWriteFailure(): void
    {
        $storage = $this->createMock(
            TicketStorageInterface::class,
        );

        $storage->expects(self::exactly(2))
            ->method('get')
            ->willReturn(null);

        $storage->expects(self::once())
            ->method('synchronized')
            ->willReturnCallback(
                static function (
                    string $key,
                    Closure $callback,
                ): AccessTicket {
                    return $callback();
                },
            );

        $storage->expects(self::once())
            ->method('put')
            ->willThrowException(
                new StorageException(
                    'Write failed.',
                    StorageException::WRITE_FAILED,
                ),
            );

        $wsaa = $this->createMock(
            WsaaClientInterface::class,
        );

        $wsaa->expects(self::once())
            ->method('login')
            ->willReturn($this->ticket());

        $manager = new TicketManager(
            config: $this->config(),
            storage: $storage,
            wsaa: $wsaa,
        );

        $this->expectException(
            StorageException::class,
        );

        $this->expectExceptionCode(
            StorageException::WRITE_FAILED,
        );

        $manager->getTicket('wsfe');
    }

    // ==========================================
    // INTEGRACION CON FILE TICKET STORAGE
    // ==========================================

    public function testPersistsTicketsAcrossManagerInstances(): void
    {
        $config = $this->config();

        $directory = self::$directory
            . DIRECTORY_SEPARATOR
            . 'persistence-'
            . bin2hex(random_bytes(8));

        $ticket = $this->ticket();

        $wsaa = $this->createMock(
            WsaaClientInterface::class,
        );

        $wsaa->expects(self::once())
            ->method('login')
            ->willReturn($ticket);

        $firstManager = new TicketManager(
            config: $config,
            storage: new FileTicketStorage($directory),
            wsaa: $wsaa,
        );

        $firstManager->getTicket('wsfe');

        $secondManager = new TicketManager(
            config: $config,
            storage: new FileTicketStorage($directory),
            wsaa: $wsaa,
        );

        $stored = $secondManager->getTicket('wsfe');

        self::assertSame(
            $ticket->token(),
            $stored->token(),
        );

        self::assertSame(
            $ticket->sign(),
            $stored->sign(),
        );

        self::assertSame(
            $ticket->generationTime->format(DATE_ATOM),
            $stored->generationTime->format(DATE_ATOM),
        );

        self::assertSame(
            $ticket->expirationTime->format(DATE_ATOM),
            $stored->expirationTime->format(DATE_ATOM),
        );
    }

    public function testUsesDefaultFileStorageWhenNotProvided(): void
    {
        $config = $this->config();

        $ticket = $this->ticket('default-storage');

        $storage = new FileTicketStorage(
            $config->ticketsDirectory(),
        );

        $key = $this->key($config);

        $storage->delete($key);

        $wsaa = $this->createMock(
            WsaaClientInterface::class,
        );

        $wsaa->expects(self::once())
            ->method('login')
            ->willReturn($ticket);

        try {
            $manager = new TicketManager(
                config: $config,
                wsaa: $wsaa,
            );

            self::assertSame(
                $ticket,
                $manager->getTicket('wsfe'),
            );

            $stored = $storage->get($key);

            self::assertInstanceOf(
                AccessTicket::class,
                $stored,
            );

            self::assertSame(
                $ticket->token(),
                $stored->token(),
            );
        } finally {
            $storage->delete($key);
        }
    }
}
