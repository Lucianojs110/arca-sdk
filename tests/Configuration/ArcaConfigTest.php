<?php

declare(strict_types=1);

namespace Webso\Arca\Tests\Configuration;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Webso\Arca\Configuration\ArcaConfig;
use Webso\Arca\Exceptions\ValidationException;

final class ArcaConfigTest extends TestCase
{
    private function validConfig(): array
    {
        return [
            'cuit' => '20123456786',
            'certificate_path' => 'certificates/certificate.crt',
            'private_key_path' => 'certificates/private.key',
            'storage_path' => 'storage',
        ];
    }

    public function testCreatesConfigurationFromConstructor(): void
    {
        $config = new ArcaConfig(
            cuit: '20123456786',
            certificatePath: 'certificate.crt',
            privateKeyPath: 'private.key',
            storagePath: 'storage',
        );

        self::assertSame('20123456786', $config->cuit);
        self::assertSame('certificate.crt', $config->certificatePath);
        self::assertSame('private.key', $config->privateKeyPath);
        self::assertSame('storage', $config->storagePath);
    }

    public function testCreatesConfigurationFromArray(): void
    {
        $config = ArcaConfig::fromArray($this->validConfig());

        self::assertSame('20123456786', $config->cuit);
        self::assertSame(
            'certificates/certificate.crt',
            $config->certificatePath,
        );
        self::assertSame(
            'certificates/private.key',
            $config->privateKeyPath,
        );
        self::assertSame('storage', $config->storagePath);
    }

    #[DataProvider('validCuitProvider')]
    public function testNormalizesCuit(string|int $cuit): void
    {
        $config = ArcaConfig::fromArray([
            ...$this->validConfig(),
            'cuit' => $cuit,
        ]);

        self::assertSame('20123456786', $config->cuit);
    }

    public static function validCuitProvider(): array
    {
        return [
            'string' => ['20123456786'],
            'integer' => [20123456786],
            'formatted' => ['20-12345678-6'],
            'whitespace' => [' 20123456786 '],
            'formatted with whitespace' => [' 20-12345678-6 '],
        ];
    }

    #[DataProvider('invalidCuitProvider')]
    public function testRejectsInvalidCuit(mixed $cuit): void
    {
        $this->expectException(ValidationException::class);
        $this->expectExceptionCode(
            ValidationException::INVALID_DOCUMENT,
        );

        ArcaConfig::fromArray([
            ...$this->validConfig(),
            'cuit' => $cuit,
        ]);
    }

    public static function invalidCuitProvider(): array
    {
        return [
            'empty' => [''],
            'short' => ['1234567890'],
            'long' => ['123456789012'],
            'letters' => ['ABCDEFGHIJK'],
            'invalid format' => ['20-1234-56786'],
            'spaces between digits' => ['20 12345678 6'],
            'boolean' => [true],
            'array' => [[]],
            'float' => [20123456786.0],
        ];
    }

    public function testUsesHomologationByDefault(): void
    {
        $config = ArcaConfig::fromArray($this->validConfig());

        self::assertFalse($config->production);
        self::assertFalse($config->isProduction());
        self::assertTrue($config->isHomologation());
        self::assertSame('homologation', $config->environment());
    }

    public function testUsesProductionWhenEnabled(): void
    {
        $config = ArcaConfig::fromArray([
            ...$this->validConfig(),
            'production' => true,
        ]);

        self::assertTrue($config->production);
        self::assertTrue($config->isProduction());
        self::assertFalse($config->isHomologation());
        self::assertSame('production', $config->environment());
    }

    #[DataProvider('requiredFieldProvider')]
    public function testRejectsMissingRequiredFields(string $field): void
    {
        $data = $this->validConfig();

        unset($data[$field]);

        $this->expectException(ValidationException::class);
        $this->expectExceptionCode(
            ValidationException::REQUIRED_FIELD,
        );

        ArcaConfig::fromArray($data);
    }

    public static function requiredFieldProvider(): array
    {
        return [
            'cuit' => ['cuit'],
            'certificate' => ['certificate_path'],
            'private key' => ['private_key_path'],
            'storage' => ['storage_path'],
        ];
    }

    #[DataProvider('invalidPathProvider')]
    public function testRejectsInvalidPathTypes(string $field): void
    {
        $this->expectException(ValidationException::class);
        $this->expectExceptionCode(
            ValidationException::INVALID_CONFIGURATION,
        );

        ArcaConfig::fromArray([
            ...$this->validConfig(),
            $field => 123,
        ]);
    }

    public static function invalidPathProvider(): array
    {
        return [
            'certificate' => ['certificate_path'],
            'private key' => ['private_key_path'],
            'storage' => ['storage_path'],
        ];
    }

    public function testRejectsEmptyCertificatePath(): void
    {
        $this->expectException(ValidationException::class);
        $this->expectExceptionCode(
            ValidationException::REQUIRED_FIELD,
        );

        ArcaConfig::fromArray([
            ...$this->validConfig(),
            'certificate_path' => ' ',
        ]);
    }

    public function testRejectsEmptyPrivateKeyPath(): void
    {
        $this->expectException(ValidationException::class);
        $this->expectExceptionCode(
            ValidationException::REQUIRED_FIELD,
        );

        ArcaConfig::fromArray([
            ...$this->validConfig(),
            'private_key_path' => '',
        ]);
    }

    public function testRejectsEmptyStoragePath(): void
    {
        $this->expectException(ValidationException::class);
        $this->expectExceptionCode(
            ValidationException::INVALID_CONFIGURATION,
        );

        ArcaConfig::fromArray([
            ...$this->validConfig(),
            'storage_path' => '',
        ]);
    }

    #[DataProvider('invalidProductionProvider')]
    public function testRejectsInvalidProductionValue(mixed $value): void
    {
        $this->expectException(ValidationException::class);
        $this->expectExceptionCode(
            ValidationException::INVALID_CONFIGURATION,
        );

        ArcaConfig::fromArray([
            ...$this->validConfig(),
            'production' => $value,
        ]);
    }

    public static function invalidProductionProvider(): array
    {
        return [
            'string true' => ['true'],
            'string false' => ['false'],
            'integer' => [1],
            'array' => [[]],
        ];
    }

    public function testPrivateKeyPasswordIsOptional(): void
    {
        $config = ArcaConfig::fromArray($this->validConfig());

        self::assertNull($config->privateKeyPassword());
    }

    public function testAcceptsPrivateKeyPassword(): void
    {
        $config = ArcaConfig::fromArray([
            ...$this->validConfig(),
            'private_key_password' => 'test-password',
        ]);

        self::assertSame(
            'test-password',
            $config->privateKeyPassword(),
        );
    }

    public function testRejectsInvalidPasswordType(): void
    {
        $this->expectException(ValidationException::class);
        $this->expectExceptionCode(
            ValidationException::INVALID_CONFIGURATION,
        );

        ArcaConfig::fromArray([
            ...$this->validConfig(),
            'private_key_password' => 123,
        ]);
    }

    public function testReturnsStorageDirectory(): void
    {
        $config = ArcaConfig::fromArray($this->validConfig());

        self::assertSame('storage', $config->storageDirectory());
    }

    public function testRejectsAccessToUnconfiguredStorage(): void
    {
        $config = new ArcaConfig(
            cuit: '20123456786',
            certificatePath: 'certificate.crt',
            privateKeyPath: 'private.key',
        );

        $this->expectException(ValidationException::class);
        $this->expectExceptionCode(
            ValidationException::INVALID_CONFIGURATION,
        );

        $config->storageDirectory();
    }

    #[DataProvider('environmentProvider')]
    public function testBuildsStorageDirectories(
        bool $production,
        string $environment,
    ): void {
        $config = ArcaConfig::fromArray([
            ...$this->validConfig(),
            'production' => $production,
        ]);

        $separator = DIRECTORY_SEPARATOR;

        self::assertSame(
            "storage{$separator}tickets{$separator}{$environment}",
            $config->ticketsDirectory(),
        );

        self::assertSame(
            "storage{$separator}certificates{$separator}{$environment}",
            $config->certificatesDirectory(),
        );

        self::assertSame(
            "storage{$separator}temp{$separator}{$environment}",
            $config->temporaryDirectory(),
        );
    }

    public static function environmentProvider(): array
    {
        return [
            'homologation' => [false, 'homologation'],
            'production' => [true, 'production'],
        ];
    }

    #[DataProvider('storagePathProvider')]
    public function testRemovesTrailingPathSeparators(string $path): void
    {
        $config = ArcaConfig::fromArray([
            ...$this->validConfig(),
            'storage_path' => $path,
        ]);

        self::assertSame(
            implode(DIRECTORY_SEPARATOR, [
                'storage',
                'tickets',
                'homologation',
            ]),
            $config->ticketsDirectory(),
        );
    }

    public static function storagePathProvider(): array
    {
        return [
            'without separator' => ['storage'],
            'forward slash' => ['storage/'],
            'backslash' => ['storage\\'],
            'multiple separators' => ['storage///'],
        ];
    }

    public function testHidesPasswordFromDebugInformation(): void
    {
        $config = ArcaConfig::fromArray([
            ...$this->validConfig(),
            'private_key_password' => 'test-secret-password',
        ]);

        $debug = $config->__debugInfo();

        self::assertSame(
            '[REDACTED]',
            $debug['privateKeyPassword'],
        );

        self::assertNotContains(
            'test-secret-password',
            $debug,
        );
    }
}
