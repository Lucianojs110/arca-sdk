<?php

declare(strict_types=1);

namespace Webso\Arca\Tests\Transport;

use PHPUnit\Framework\TestCase;
use Webso\Arca\Exceptions\ValidationException;
use Webso\Arca\Transport\SoapClientFactory;

final class SoapClientFactoryTest extends TestCase
{
    public function testAcceptsDefaultConfiguration(): void
    {
        self::assertInstanceOf(
            SoapClientFactory::class,
            new SoapClientFactory(),
        );
    }

    public function testAcceptsCustomConfiguration(): void
    {
        self::assertInstanceOf(
            SoapClientFactory::class,
            new SoapClientFactory(
                connectionTimeout: 30,
                cacheWsdl: false,
            ),
        );
    }

    public function testRejectsInvalidConnectionTimeout(): void
    {
        $this->expectException(ValidationException::class);

        $this->expectExceptionCode(
            ValidationException::INVALID_CONFIGURATION,
        );

        new SoapClientFactory(connectionTimeout: 0);
    }

    public function testRejectsInvalidWsdlUrl(): void
    {
        $this->expectException(ValidationException::class);

        $this->expectExceptionCode(
            ValidationException::INVALID_CONFIGURATION,
        );

        (new SoapClientFactory())->create(
            'invalid-url',
            'https://example.com/service',
        );
    }

    public function testRejectsInsecureEndpoint(): void
    {
        $this->expectException(ValidationException::class);

        $this->expectExceptionCode(
            ValidationException::INVALID_CONFIGURATION,
        );

        (new SoapClientFactory())->create(
            'https://example.com/service?WSDL',
            'http://example.com/service',
        );
    }
}
