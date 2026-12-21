<?php

declare(strict_types=1);

namespace Webso\Arca\Tests\Auth;

use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Webso\Arca\Auth\AccessTicket;
use Webso\Arca\Auth\FileTicketStorage;
use Webso\Arca\Contracts\TicketStorageInterface;
use Webso\Arca\Exceptions\StorageException;
use Webso\Arca\Exceptions\ValidationException;

final class FileTicketStorageTest extends TestCase
{
    private string $directory;

    private FileTicketStorage $storage;

    // ==========================================
    // PREPARAR ENTORNO TEMPORAL
    // ==========================================

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir()
            . DIRECTORY_SEPARATOR
            . 'arca-ticket-tests-'
            . bin2hex(random_bytes(8));

        $this->storage = new FileTicketStorage(
            $this->directory,
        );
    }

    protected function tearDown(): void
    {
        if (isset($this->directory)) {
            $this->removeDirectory($this->directory);
        }
    }

    private function removeDirectory(string $directory): void
    {
        if (!is_dir($directory)) {
            return;
        }

        foreach (
            scandir($directory) ?: []
            as $entry
        ) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }

            $path = $directory
                . DIRECTORY_SEPARATOR
                . $entry;

            if (is_dir($path) && !is_link($path)) {
                $this->removeDirectory($path);
            } else {
                unlink($path);
            }
        }

        rmdir($directory);
    }

    // ==========================================
    // GENERAR DATOS DE PRUEBA
    // ==========================================

    private function key(
        string $value = 'test-ticket',
    ): string {
        return hash('sha256', $value);
    }

    private function ticket(
        string $token = 'test-token',
        string $sign = 'test-sign',
    ): AccessTicket {
        return new AccessTicket(
            token: $token,
            sign: $sign,
            generationTime: new DateTimeImmutable(
                '2026-01-01T12:00:00+00:00',
            ),
            expirationTime: new DateTimeImmutable(
                '2026-01-02T00:00:00+00:00',
            ),
        );
    }

    private function ticketPath(string $key): string
    {
        return $this->directory
            . DIRECTORY_SEPARATOR
            . $key
            . '.json';
    }

    private function lockPath(string $key): string
    {
        return $this->directory
            . DIRECTORY_SEPARATOR
            . $key
            . '.lock';
    }

    private function validData(): array
    {
        return [
            'token' => 'test-token',
            'sign' => 'test-sign',
            'generation_time' => '2026-01-01T12:00:00+00:00',
            'expiration_time' => '2026-01-02T00:00:00+00:00',
        ];
    }

    private function writeRaw(
        string $key,
        string $contents,
    ): void {
        self::assertNotFalse(
            file_put_contents(
                $this->ticketPath($key),
                $contents,
            ),
        );
    }

    private function writeData(
        string $key,
        array $data,
    ): void {
        $this->writeRaw(
            $key,
            json_encode(
                $data,
                JSON_THROW_ON_ERROR,
            ),
        );
    }

    private function assertTicketsEqual(
        AccessTicket $expected,
        ?AccessTicket $actual,
    ): void {
        self::assertInstanceOf(
            AccessTicket::class,
            $actual,
        );

        self::assertSame(
            $expected->token(),
            $actual->token(),
        );

        self::assertSame(
            $expected->sign(),
            $actual->sign(),
        );

        self::assertSame(
            $expected->generationTime->format(DATE_ATOM),
            $actual->generationTime->format(DATE_ATOM),
        );

        self::assertSame(
            $expected->expirationTime->format(DATE_ATOM),
            $actual->expirationTime->format(DATE_ATOM),
        );
    }

    // ==========================================
    // CONTRATO DE ALMACENAMIENTO
    // ==========================================

    public function testImplementsStorageInterface(): void
    {
        self::assertInstanceOf(
            TicketStorageInterface::class,
            $this->storage,
        );
    }

    // ==========================================
    // CREACION DE DIRECTORIOS
    // ==========================================

    public function testCreatesStorageDirectory(): void
    {
        self::assertDirectoryExists(
            $this->directory,
        );
    }

    public function testAcceptsExistingDirectory(): void
    {
        $storage = new FileTicketStorage(
            $this->directory,
        );

        self::assertInstanceOf(
            FileTicketStorage::class,
            $storage,
        );
    }

    public function testCreatesNestedDirectories(): void
    {
        $directory = $this->directory
            . DIRECTORY_SEPARATOR
            . 'homologation'
            . DIRECTORY_SEPARATOR
            . 'tickets';

        new FileTicketStorage($directory);

        self::assertDirectoryExists($directory);
    }

    public function testAcceptsDirectoryWithTrailingSeparator(): void
    {
        $storage = new FileTicketStorage(
            $this->directory . DIRECTORY_SEPARATOR,
        );

        $key = $this->key();

        $storage->put($key, $this->ticket());

        self::assertFileExists(
            $this->ticketPath($key),
        );
    }

    #[DataProvider('emptyDirectoryProvider')]
    public function testRejectsEmptyDirectory(
        string $directory,
    ): void {
        $this->expectException(
            ValidationException::class,
        );

        $this->expectExceptionCode(
            ValidationException::INVALID_CONFIGURATION,
        );

        new FileTicketStorage($directory);
    }

    public static function emptyDirectoryProvider(): array
    {
        return [
            'empty' => [''],
            'spaces' => ['   '],
            'whitespace' => ["\n\r\t"],
        ];
    }

    public function testRejectsFileAsStorageDirectory(): void
    {
        $path = $this->directory
            . DIRECTORY_SEPARATOR
            . 'not-a-directory';

        file_put_contents($path, 'test');

        $this->expectException(
            StorageException::class,
        );

        $this->expectExceptionCode(
            StorageException::DIRECTORY_CREATION_FAILED,
        );

        new FileTicketStorage($path);
    }

    // ==========================================
    // GUARDAR Y RECUPERAR TICKETS
    // ==========================================

    public function testReturnsNullForMissingTicket(): void
    {
        self::assertNull(
            $this->storage->get($this->key()),
        );
    }

    public function testStoresTicket(): void
    {
        $key = $this->key();

        $this->storage->put(
            $key,
            $this->ticket(),
        );

        self::assertFileExists(
            $this->ticketPath($key),
        );
    }

    public function testRetrievesStoredTicket(): void
    {
        $key = $this->key();

        $ticket = $this->ticket();

        $this->storage->put($key, $ticket);

        $this->assertTicketsEqual(
            $ticket,
            $this->storage->get($key),
        );
    }

    public function testStoresTicketAsJson(): void
    {
        $key = $this->key();

        $this->storage->put(
            $key,
            $this->ticket(),
        );

        $contents = file_get_contents(
            $this->ticketPath($key),
        );

        self::assertNotFalse($contents);

        $data = json_decode(
            $contents,
            true,
            512,
            JSON_THROW_ON_ERROR,
        );

        self::assertSame(
            $this->validData(),
            $data,
        );
    }

    public function testPersistsAcrossStorageInstances(): void
    {
        $key = $this->key();

        $ticket = $this->ticket();

        $this->storage->put($key, $ticket);

        $anotherStorage = new FileTicketStorage(
            $this->directory,
        );

        $this->assertTicketsEqual(
            $ticket,
            $anotherStorage->get($key),
        );
    }

    public function testOverwritesExistingTicket(): void
    {
        $key = $this->key();

        $original = $this->ticket(
            'original-token',
            'original-sign',
        );

        $replacement = $this->ticket(
            'replacement-token',
            'replacement-sign',
        );

        $this->storage->put($key, $original);

        $this->storage->put($key, $replacement);

        $this->assertTicketsEqual(
            $replacement,
            $this->storage->get($key),
        );
    }

    public function testPreservesSpecialCharacters(): void
    {
        $key = $this->key();

        $ticket = $this->ticket(
            'token+/=<>áéíóú',
            'sign+/=<>ñ',
        );

        $this->storage->put($key, $ticket);

        $this->assertTicketsEqual(
            $ticket,
            $this->storage->get($key),
        );
    }

    public function testPreservesLargeTicketContents(): void
    {
        $key = $this->key();

        $ticket = $this->ticket(
            str_repeat('a', 32768),
            str_repeat('b', 32768),
        );

        $this->storage->put($key, $ticket);

        $this->assertTicketsEqual(
            $ticket,
            $this->storage->get($key),
        );
    }

    public function testCanRetrieveExpiredTicket(): void
    {
        $key = $this->key();

        $ticket = new AccessTicket(
            token: 'expired-token',
            sign: 'expired-sign',
            generationTime: new DateTimeImmutable(
                '2000-01-01T00:00:00+00:00',
            ),
            expirationTime: new DateTimeImmutable(
                '2000-01-02T00:00:00+00:00',
            ),
        );

        $this->storage->put($key, $ticket);

        $stored = $this->storage->get($key);

        $this->assertTicketsEqual(
            $ticket,
            $stored,
        );

        self::assertTrue($stored->isExpired());
    }

    // ==========================================
    // AISLAMIENTO DE TICKETS
    // ==========================================

    public function testDifferentKeysStoreIndependentTickets(): void
    {
        $firstKey = $this->key('first');

        $secondKey = $this->key('second');

        $firstTicket = $this->ticket(
            'first-token',
            'first-sign',
        );

        $secondTicket = $this->ticket(
            'second-token',
            'second-sign',
        );

        $this->storage->put(
            $firstKey,
            $firstTicket,
        );

        $this->storage->put(
            $secondKey,
            $secondTicket,
        );

        $this->assertTicketsEqual(
            $firstTicket,
            $this->storage->get($firstKey),
        );

        $this->assertTicketsEqual(
            $secondTicket,
            $this->storage->get($secondKey),
        );
    }

    public function testDifferentDirectoriesAreIsolated(): void
    {
        $homologation = new FileTicketStorage(
            $this->directory
                . DIRECTORY_SEPARATOR
                . 'homologation',
        );

        $production = new FileTicketStorage(
            $this->directory
                . DIRECTORY_SEPARATOR
                . 'production',
        );

        $key = $this->key();

        $homologationTicket = $this->ticket(
            'homologation-token',
        );

        $productionTicket = $this->ticket(
            'production-token',
        );

        $homologation->put(
            $key,
            $homologationTicket,
        );

        self::assertNull(
            $production->get($key),
        );

        $production->put(
            $key,
            $productionTicket,
        );

        $this->assertTicketsEqual(
            $homologationTicket,
            $homologation->get($key),
        );

        $this->assertTicketsEqual(
            $productionTicket,
            $production->get($key),
        );
    }

    public function testOverwritingOneTicketDoesNotAffectAnother(): void
    {
        $firstKey = $this->key('first');

        $secondKey = $this->key('second');

        $firstTicket = $this->ticket('first-token');

        $secondTicket = $this->ticket('second-token');

        $replacement = $this->ticket('replacement-token');

        $this->storage->put(
            $firstKey,
            $firstTicket,
        );

        $this->storage->put(
            $secondKey,
            $secondTicket,
        );

        $this->storage->put(
            $firstKey,
            $replacement,
        );

        $this->assertTicketsEqual(
            $replacement,
            $this->storage->get($firstKey),
        );

        $this->assertTicketsEqual(
            $secondTicket,
            $this->storage->get($secondKey),
        );
    }

    // ==========================================
    // ELIMINACION DE TICKETS
    // ==========================================

    public function testDeletesExistingTicket(): void
    {
        $key = $this->key();

        $this->storage->put(
            $key,
            $this->ticket(),
        );

        $this->storage->delete($key);

        self::assertFileDoesNotExist(
            $this->ticketPath($key),
        );

        self::assertNull(
            $this->storage->get($key),
        );
    }

    public function testDeletingMissingTicketIsSafe(): void
    {
        $key = $this->key();

        $this->storage->delete($key);

        self::assertNull(
            $this->storage->get($key),
        );
    }

    public function testCanDeleteTicketMultipleTimes(): void
    {
        $key = $this->key();

        $this->storage->put(
            $key,
            $this->ticket(),
        );

        $this->storage->delete($key);

        $this->storage->delete($key);

        self::assertNull(
            $this->storage->get($key),
        );
    }

    public function testDeletingOneTicketDoesNotDeleteOthers(): void
    {
        $firstKey = $this->key('first');

        $secondKey = $this->key('second');

        $secondTicket = $this->ticket(
            'second-token',
        );

        $this->storage->put(
            $firstKey,
            $this->ticket('first-token'),
        );

        $this->storage->put(
            $secondKey,
            $secondTicket,
        );

        $this->storage->delete($firstKey);

        self::assertNull(
            $this->storage->get($firstKey),
        );

        $this->assertTicketsEqual(
            $secondTicket,
            $this->storage->get($secondKey),
        );
    }

    // ==========================================
    // ARCHIVOS JSON CORRUPTOS
    // ==========================================

    #[DataProvider('invalidJsonProvider')]
    public function testReturnsNullForInvalidJson(
        string $contents,
    ): void {
        $key = $this->key();

        $this->writeRaw($key, $contents);

        self::assertNull(
            $this->storage->get($key),
        );
    }

    public static function invalidJsonProvider(): array
    {
        return [
            'empty' => [''],
            'whitespace' => ['   '],
            'invalid text' => ['invalid-json'],
            'incomplete object' => ['{"token":'],
            'null' => ['null'],
            'boolean' => ['true'],
            'number' => ['123'],
            'string' => ['"ticket"'],
            'empty array' => ['[]'],
            'empty object' => ['{}'],
        ];
    }

    // ==========================================
    // CAMPOS OBLIGATORIOS
    // ==========================================

    #[DataProvider('requiredFieldProvider')]
    public function testReturnsNullForMissingField(
        string $field,
    ): void {
        $key = $this->key();

        $data = $this->validData();

        unset($data[$field]);

        $this->writeData($key, $data);

        self::assertNull(
            $this->storage->get($key),
        );
    }

    public static function requiredFieldProvider(): array
    {
        return [
            'token' => ['token'],
            'sign' => ['sign'],
            'generation time' => ['generation_time'],
            'expiration time' => ['expiration_time'],
        ];
    }

    #[DataProvider('invalidFieldProvider')]
    public function testReturnsNullForInvalidField(
        string $field,
        mixed $value,
    ): void {
        $key = $this->key();

        $data = $this->validData();

        $data[$field] = $value;

        $this->writeData($key, $data);

        self::assertNull(
            $this->storage->get($key),
        );
    }

    public static function invalidFieldProvider(): array
    {
        $cases = [];

        $fields = [
            'token',
            'sign',
            'generation_time',
            'expiration_time',
        ];

        $values = [
            'null' => null,
            'empty' => '',
            'whitespace' => '   ',
            'integer' => 123,
            'boolean' => true,
            'array' => [],
        ];

        foreach ($fields as $field) {
            foreach ($values as $name => $value) {
                $cases[$field . ' ' . $name] = [
                    $field,
                    $value,
                ];
            }
        }

        return $cases;
    }

    // ==========================================
    // VALIDACION DE FECHAS
    // ==========================================

    #[DataProvider('invalidDateProvider')]
    public function testReturnsNullForInvalidDates(
        string $date,
    ): void {
        $key = $this->key();

        $data = $this->validData();

        $data['generation_time'] = $date;

        $this->writeData($key, $data);

        self::assertNull(
            $this->storage->get($key),
        );
    }

    public static function invalidDateProvider(): array
    {
        return [
            'invalid text' => ['invalid-date'],
            'relative date' => ['tomorrow'],
            'date only' => ['2026-01-01'],
            'missing timezone' => [
                '2026-01-01T12:00:00',
            ],
            'invalid month' => [
                '2026-13-01T12:00:00+00:00',
            ],
            'invalid day' => [
                '2026-02-30T12:00:00+00:00',
            ],
            'invalid hour' => [
                '2026-01-01T25:00:00+00:00',
            ],
            'invalid minute' => [
                '2026-01-01T12:99:00+00:00',
            ],
            'invalid format' => [
                '01/01/2026 12:00:00',
            ],
        ];
    }

    public function testRejectsExpirationBeforeGeneration(): void
    {
        $key = $this->key();

        $data = $this->validData();

        $data['expiration_time'] =
            '2026-01-01T11:00:00+00:00';

        $this->writeData($key, $data);

        self::assertNull(
            $this->storage->get($key),
        );
    }

    public function testRejectsExpirationEqualToGeneration(): void
    {
        $key = $this->key();

        $data = $this->validData();

        $data['expiration_time'] =
            $data['generation_time'];

        $this->writeData($key, $data);

        self::assertNull(
            $this->storage->get($key),
        );
    }

    public function testAcceptsUtcZuluDates(): void
    {
        $key = $this->key();

        $data = $this->validData();

        $data['generation_time'] =
            '2026-01-01T12:00:00Z';

        $data['expiration_time'] =
            '2026-01-02T00:00:00Z';

        $this->writeData($key, $data);

        $this->assertTicketsEqual(
            $this->ticket(),
            $this->storage->get($key),
        );
    }

    public function testAcceptsDatesWithTimezoneOffset(): void
    {
        $key = $this->key();

        $ticket = new AccessTicket(
            token: 'test-token',
            sign: 'test-sign',
            generationTime: new DateTimeImmutable(
                '2026-01-01T09:00:00-03:00',
            ),
            expirationTime: new DateTimeImmutable(
                '2026-01-01T21:00:00-03:00',
            ),
        );

        $this->storage->put($key, $ticket);

        $this->assertTicketsEqual(
            $ticket,
            $this->storage->get($key),
        );
    }

    public function testAcceptsFractionalSeconds(): void
    {
        $key = $this->key();

        $data = $this->validData();

        $data['generation_time'] =
            '2026-01-01T12:00:00.123456+00:00';

        $this->writeData($key, $data);

        $ticket = $this->storage->get($key);

        self::assertInstanceOf(
            AccessTicket::class,
            $ticket,
        );

        self::assertSame(
            '123456',
            $ticket->generationTime->format('u'),
        );
    }

    public function testIgnoresAdditionalJsonFields(): void
    {
        $key = $this->key();

        $data = $this->validData();

        $data['additional_field'] = 'ignored';

        $this->writeData($key, $data);

        $this->assertTicketsEqual(
            $this->ticket(),
            $this->storage->get($key),
        );
    }

    public function testCanReplaceCorruptedTicket(): void
    {
        $key = $this->key();

        $this->writeRaw($key, 'invalid-json');

        self::assertNull(
            $this->storage->get($key),
        );

        $ticket = $this->ticket();

        $this->storage->put($key, $ticket);

        $this->assertTicketsEqual(
            $ticket,
            $this->storage->get($key),
        );
    }

    // ==========================================
    // SEGURIDAD DE LAS CLAVES
    // ==========================================

    #[DataProvider('invalidKeyProvider')]
    public function testGetRejectsInvalidKey(
        string $key,
    ): void {
        $this->expectException(
            ValidationException::class,
        );

        $this->expectExceptionCode(
            ValidationException::INVALID_FIELD,
        );

        $this->storage->get($key);
    }

    #[DataProvider('invalidKeyProvider')]
    public function testPutRejectsInvalidKey(
        string $key,
    ): void {
        $this->expectException(
            ValidationException::class,
        );

        $this->expectExceptionCode(
            ValidationException::INVALID_FIELD,
        );

        $this->storage->put(
            $key,
            $this->ticket(),
        );
    }

    #[DataProvider('invalidKeyProvider')]
    public function testDeleteRejectsInvalidKey(
        string $key,
    ): void {
        $this->expectException(
            ValidationException::class,
        );

        $this->expectExceptionCode(
            ValidationException::INVALID_FIELD,
        );

        $this->storage->delete($key);
    }

    #[DataProvider('invalidKeyProvider')]
    public function testSynchronizedRejectsInvalidKey(
        string $key,
    ): void {
        $this->expectException(
            ValidationException::class,
        );

        $this->expectExceptionCode(
            ValidationException::INVALID_FIELD,
        );

        $this->storage->synchronized(
            $key,
            fn(): AccessTicket => $this->ticket(),
        );
    }

    public static function invalidKeyProvider(): array
    {
        return [
            'empty' => [''],
            'short hash' => [str_repeat('a', 63)],
            'long hash' => [str_repeat('a', 65)],
            'uppercase' => [str_repeat('A', 64)],
            'non hexadecimal' => [str_repeat('g', 64)],
            'plain text' => ['wsfe'],
            'path traversal' => ['../ticket'],
            'windows traversal' => ['..\\ticket'],
            'absolute path' => ['/tmp/ticket'],
            'windows absolute path' => ['C:\\ticket'],
            'extension' => [
                str_repeat('a', 64) . '.json',
            ],
            'leading whitespace' => [
                ' ' . str_repeat('a', 64),
            ],
            'trailing newline' => [
                str_repeat('a', 64) . "\n",
            ],
            'null byte' => [
                str_repeat('a', 64) . "\0",
            ],
        ];
    }

    // ==========================================
    // BLOQUEO SINCRONIZADO
    // ==========================================

    public function testSynchronizedReturnsCallbackTicket(): void
    {
        $ticket = $this->ticket();

        $result = $this->storage->synchronized(
            $this->key(),
            fn(): AccessTicket => $ticket,
        );

        self::assertSame(
            $ticket,
            $result,
        );
    }

    public function testSynchronizedExecutesCallbackOnce(): void
    {
        $executions = 0;

        $this->storage->synchronized(
            $this->key(),
            function () use (&$executions): AccessTicket {
                $executions++;

                return $this->ticket();
            },
        );

        self::assertSame(1, $executions);
    }

    public function testSynchronizedCreatesLockFile(): void
    {
        $key = $this->key();

        $this->storage->synchronized(
            $key,
            fn(): AccessTicket => $this->ticket(),
        );

        self::assertFileExists(
            $this->lockPath($key),
        );
    }

    public function testCanStoreTicketInsideSynchronizedCallback(): void
    {
        $key = $this->key();

        $ticket = $this->ticket();

        $result = $this->storage->synchronized(
            $key,
            function () use ($key, $ticket): AccessTicket {
                $this->storage->put($key, $ticket);

                return $ticket;
            },
        );

        self::assertSame($ticket, $result);

        $this->assertTicketsEqual(
            $ticket,
            $this->storage->get($key),
        );
    }

    public function testCanReadTicketInsideSynchronizedCallback(): void
    {
        $key = $this->key();

        $ticket = $this->ticket();

        $this->storage->put($key, $ticket);

        $result = $this->storage->synchronized(
            $key,
            fn(): AccessTicket => $this->storage->get($key),
        );

        $this->assertTicketsEqual(
            $ticket,
            $result,
        );
    }

    public function testSynchronizedUsesDifferentLocksForDifferentKeys(): void
    {
        $firstKey = $this->key('first');

        $secondKey = $this->key('second');

        $this->storage->synchronized(
            $firstKey,
            fn(): AccessTicket => $this->ticket(),
        );

        $this->storage->synchronized(
            $secondKey,
            fn(): AccessTicket => $this->ticket(),
        );

        self::assertFileExists(
            $this->lockPath($firstKey),
        );

        self::assertFileExists(
            $this->lockPath($secondKey),
        );

        self::assertNotSame(
            $this->lockPath($firstKey),
            $this->lockPath($secondKey),
        );
    }

    #[DataProvider('invalidCallbackResultProvider')]
    public function testRejectsInvalidCallbackResult(
        mixed $value,
    ): void {
        $this->expectException(
            StorageException::class,
        );

        $this->expectExceptionCode(
            StorageException::INVALID_CALLBACK_RESULT,
        );

        $this->storage->synchronized(
            $this->key(),
            fn() => $value,
        );
    }

    public static function invalidCallbackResultProvider(): array
    {
        return [
            'null' => [null],
            'boolean' => [true],
            'integer' => [123],
            'string' => ['ticket'],
            'array' => [[]],
            'object' => [new \stdClass()],
        ];
    }

    public function testPropagatesCallbackException(): void
    {
        $this->expectException(
            \RuntimeException::class,
        );

        $this->expectExceptionMessage(
            'Callback failed.',
        );

        $this->storage->synchronized(
            $this->key(),
            function (): AccessTicket {
                throw new \RuntimeException(
                    'Callback failed.',
                );
            },
        );
    }

    // ==========================================
    // COMPROBAR LIBERACION DEL BLOQUEO
    // ==========================================

    private function assertLockReleased(
        string $key,
    ): void {
        $handle = fopen(
            $this->lockPath($key),
            'c+b',
        );

        self::assertNotFalse($handle);

        try {
            self::assertTrue(
                flock(
                    $handle,
                    LOCK_EX | LOCK_NB,
                ),
                'The ticket lock was not released.',
            );

            flock($handle, LOCK_UN);
        } finally {
            fclose($handle);
        }
    }

    public function testReleasesLockAfterSuccessfulCallback(): void
    {
        $key = $this->key();

        $this->storage->synchronized(
            $key,
            fn(): AccessTicket => $this->ticket(),
        );

        $this->assertLockReleased($key);
    }

    public function testReleasesLockAfterCallbackException(): void
    {
        $key = $this->key();

        try {
            $this->storage->synchronized(
                $key,
                function (): AccessTicket {
                    throw new \RuntimeException(
                        'Callback failed.',
                    );
                },
            );

            self::fail(
                'Expected callback exception.',
            );
        } catch (\RuntimeException $exception) {
            self::assertSame(
                'Callback failed.',
                $exception->getMessage(),
            );
        }

        $this->assertLockReleased($key);
    }

    public function testReleasesLockAfterInvalidCallbackResult(): void
    {
        $key = $this->key();

        try {
            $this->storage->synchronized(
                $key,
                fn() => null,
            );

            self::fail(
                'Expected storage exception.',
            );
        } catch (StorageException $exception) {
            self::assertSame(
                StorageException::INVALID_CALLBACK_RESULT,
                $exception->getCode(),
            );
        }

        $this->assertLockReleased($key);
    }

    public function testDeletingTicketDoesNotDeleteLockFile(): void
    {
        $key = $this->key();

        $this->storage->synchronized(
            $key,
            function () use ($key): AccessTicket {
                $ticket = $this->ticket();

                $this->storage->put($key, $ticket);

                return $ticket;
            },
        );

        $this->storage->delete($key);

        self::assertFileDoesNotExist(
            $this->ticketPath($key),
        );

        self::assertFileExists(
            $this->lockPath($key),
        );
    }

    // ==========================================
    // MANEJO DE ERRORES DE ALMACENAMIENTO
    // ==========================================

    public function testRejectsInvalidUtf8DuringSerialization(): void
    {
        $ticket = $this->ticket(
            "\xB1\x31",
        );

        $this->expectException(
            StorageException::class,
        );

        $this->expectExceptionCode(
            StorageException::SERIALIZATION_FAILED,
        );

        $this->storage->put(
            $this->key(),
            $ticket,
        );
    }

    public function testFailsWhenStorageDirectoryDisappears(): void
    {
        rmdir($this->directory);

        $this->expectException(
            StorageException::class,
        );

        $this->expectExceptionCode(
            StorageException::TEMPORARY_FILE_FAILED,
        );

        $this->storage->put(
            $this->key(),
            $this->ticket(),
        );
    }

    public function testFailsWhenLockPathIsDirectory(): void
    {
        $key = $this->key();

        mkdir($this->lockPath($key));

        $this->expectException(
            StorageException::class,
        );

        $this->expectExceptionCode(
            StorageException::LOCK_FAILED,
        );

        $this->storage->synchronized(
            $key,
            fn(): AccessTicket => $this->ticket(),
        );
    }

    public function testFailsWhenTicketPathIsDirectory(): void
    {
        $key = $this->key();

        mkdir($this->ticketPath($key));

        $this->expectException(
            StorageException::class,
        );

        $this->expectExceptionCode(
            StorageException::WRITE_FAILED,
        );

        $this->storage->put(
            $key,
            $this->ticket(),
        );
    }

    // ==========================================
    // ARCHIVOS TEMPORALES
    // ==========================================

    private function temporaryFiles(): array
    {
        return glob(
            $this->directory
                . DIRECTORY_SEPARATOR
                . '*.tmp',
        ) ?: [];
    }

    public function testDoesNotLeaveTemporaryFilesAfterWriting(): void
    {
        $this->storage->put(
            $this->key(),
            $this->ticket(),
        );

        self::assertSame(
            [],
            $this->temporaryFiles(),
        );
    }

    public function testDoesNotLeaveTemporaryFilesAfterOverwriting(): void
    {
        $key = $this->key();

        $this->storage->put(
            $key,
            $this->ticket('original'),
        );

        $this->storage->put(
            $key,
            $this->ticket('replacement'),
        );

        self::assertSame(
            [],
            $this->temporaryFiles(),
        );
    }

    public function testRemovesTemporaryFilesAfterWriteFailure(): void
    {
        $key = $this->key();

        mkdir($this->ticketPath($key));

        try {
            $this->storage->put(
                $key,
                $this->ticket(),
            );

            self::fail(
                'Expected storage exception.',
            );
        } catch (StorageException $exception) {
            self::assertSame(
                StorageException::WRITE_FAILED,
                $exception->getCode(),
            );
        }

        self::assertSame(
            [],
            $this->temporaryFiles(),
        );
    }

    // ==========================================
    // PERMISOS EN LINUX Y UNIX
    // ==========================================

    private function requireUnixPermissions(): void
    {
        if (PHP_OS_FAMILY === 'Windows') {
            self::markTestSkipped(
                'Unix permissions are not available on Windows.',
            );
        }
    }

    public function testCreatesPrivateStorageDirectory(): void
    {
        $this->requireUnixPermissions();

        clearstatcache(true, $this->directory);

        self::assertSame(
            0700,
            fileperms($this->directory) & 0777,
        );
    }

    public function testCreatesPrivateTicketFile(): void
    {
        $this->requireUnixPermissions();

        $key = $this->key();

        $this->storage->put(
            $key,
            $this->ticket(),
        );

        $path = $this->ticketPath($key);

        clearstatcache(true, $path);

        self::assertSame(
            0600,
            fileperms($path) & 0777,
        );
    }

    public function testCreatesPrivateLockFile(): void
    {
        $this->requireUnixPermissions();

        $key = $this->key();

        $this->storage->synchronized(
            $key,
            fn(): AccessTicket => $this->ticket(),
        );

        $path = $this->lockPath($key);

        clearstatcache(true, $path);

        self::assertSame(
            0600,
            fileperms($path) & 0777,
        );
    }

    public function testRejectsPublicStorageDirectory(): void
    {
        $this->requireUnixPermissions();

        $directory = $this->directory
            . DIRECTORY_SEPARATOR
            . 'public';

        mkdir($directory, 0755);

        chmod($directory, 0755);

        clearstatcache(true, $directory);

        $this->expectException(
            StorageException::class,
        );

        $this->expectExceptionCode(
            StorageException::INVALID_PERMISSIONS,
        );

        new FileTicketStorage($directory);
    }
}
