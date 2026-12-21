<?php

declare(strict_types=1);

namespace Webso\Arca\Tests\Auth;

use DateTimeImmutable;
use DOMDocument;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use SimpleXMLElement;
use Webso\Arca\Auth\LoginTicketRequest;
use Webso\Arca\Exceptions\AuthenticationException;

final class LoginTicketRequestTest extends TestCase
{
    private function request(): LoginTicketRequest
    {
        return new LoginTicketRequest();
    }

    private function fixedTime(): DateTimeImmutable
    {
        return new DateTimeImmutable(
            '2026-01-01T12:00:00+00:00',
        );
    }

    private function parseXml(string $xml): SimpleXMLElement
    {
        return new SimpleXMLElement($xml);
    }

    // ==========================================
    // GENERACION DEL XML
    // ==========================================

    public function testGeneratesValidXml(): void
    {
        $xml = $this->request()->build(
            'wsfe',
            $this->fixedTime(),
        );

        $document = new DOMDocument();

        self::assertTrue($document->loadXML($xml));
        self::assertSame('1.0', $document->xmlVersion);
        self::assertSame('UTF-8', $document->encoding);
    }

    public function testGeneratesCorrectRootElement(): void
    {
        $xml = $this->parseXml(
            $this->request()->build(
                'wsfe',
                $this->fixedTime(),
            ),
        );

        self::assertSame(
            'loginTicketRequest',
            $xml->getName(),
        );

        self::assertSame(
            '1.0',
            (string) $xml['version'],
        );
    }

    public function testGeneratesRequiredXmlElements(): void
    {
        $xml = $this->parseXml(
            $this->request()->build(
                'wsfe',
                $this->fixedTime(),
            ),
        );

        self::assertTrue(isset($xml->header));
        self::assertTrue(isset($xml->header->uniqueId));
        self::assertTrue(isset($xml->header->generationTime));
        self::assertTrue(isset($xml->header->expirationTime));
        self::assertTrue(isset($xml->service));

        self::assertCount(1, $xml->header);
        self::assertCount(1, $xml->service);
    }

    public function testGeneratesCorrectElementOrder(): void
    {
        $xml = $this->parseXml(
            $this->request()->build(
                'wsfe',
                $this->fixedTime(),
            ),
        );

        $rootElements = [];

        foreach ($xml->children() as $element) {
            $rootElements[] = $element->getName();
        }

        self::assertSame(
            ['header', 'service'],
            $rootElements,
        );

        $headerElements = [];

        foreach ($xml->header->children() as $element) {
            $headerElements[] = $element->getName();
        }

        self::assertSame(
            [
                'uniqueId',
                'generationTime',
                'expirationTime',
            ],
            $headerElements,
        );
    }

    // ==========================================
    // SERVICIOS WEB
    // ==========================================

    #[DataProvider('validServiceProvider')]
    public function testAcceptsValidServices(
        string $service,
        string $expected,
    ): void {
        $xml = $this->parseXml(
            $this->request()->build(
                $service,
                $this->fixedTime(),
            ),
        );

        self::assertSame(
            $expected,
            (string) $xml->service,
        );
    }

    public static function validServiceProvider(): array
    {
        return [
            'wsfe' => ['wsfe', 'wsfe'],

            'padron a5' => [
                'ws_sr_padron_a5',
                'ws_sr_padron_a5',
            ],

            'arbccf' => ['arbccf', 'arbccf'],

            'uppercase' => ['WSFE', 'WSFE'],

            'numbers' => ['service123', 'service123'],

            'underscore' => [
                'service_test',
                'service_test',
            ],

            'hyphen' => [
                'service-test',
                'service-test',
            ],

            'minimum length' => ['abc', 'abc'],

            'maximum length' => [
                str_repeat('a', 32),
                str_repeat('a', 32),
            ],

            'leading whitespace' => [
                '  wsfe',
                'wsfe',
            ],

            'trailing whitespace' => [
                'wsfe  ',
                'wsfe',
            ],

            'surrounding whitespace' => [
                '  wsfe  ',
                'wsfe',
            ],
        ];
    }

    #[DataProvider('invalidServiceProvider')]
    public function testRejectsInvalidServices(
        string $service,
    ): void {
        $this->expectException(
            AuthenticationException::class,
        );

        $this->expectExceptionCode(
            AuthenticationException::INVALID_SERVICE,
        );

        $this->request()->build(
            $service,
            $this->fixedTime(),
        );
    }

    public static function invalidServiceProvider(): array
    {
        return [
            'empty' => [''],
            'whitespace' => ['   '],
            'one character' => ['a'],
            'two characters' => ['ab'],
            'too long' => [str_repeat('a', 33)],
            'starts with number' => ['1wsfe'],
            'starts with underscore' => ['_wsfe'],
            'starts with hyphen' => ['-wsfe'],
            'contains spaces' => ['ws fe'],
            'contains slash' => ['ws/fe'],
            'contains dot' => ['ws.fe'],
            'contains colon' => ['ws:fe'],
            'contains ampersand' => ['ws&fe'],
            'contains angle brackets' => ['<wsfe>'],
            'contains quotes' => ['ws"fe'],
            'contains unicode' => ['servício'],
            'contains newline' => ["ws\nfe"],
            'contains null byte' => ["ws\0fe"],
            'xml injection' => [
                'wsfe</service><service>other',
            ],
        ];
    }

    // ==========================================
    // IDENTIFICADOR UNICO
    // ==========================================

    public function testGeneratesNumericUniqueId(): void
    {
        $xml = $this->parseXml(
            $this->request()->build(
                'wsfe',
                $this->fixedTime(),
            ),
        );

        $uniqueId = (string) $xml->header->uniqueId;

        self::assertMatchesRegularExpression(
            '/\A[0-9]+\z/',
            $uniqueId,
        );
    }

    public function testUniqueIdIsWithinAllowedRange(): void
    {
        $xml = $this->parseXml(
            $this->request()->build(
                'wsfe',
                $this->fixedTime(),
            ),
        );

        $uniqueId = (int) $xml->header->uniqueId;

        self::assertGreaterThanOrEqual(1, $uniqueId);

        self::assertLessThanOrEqual(
            2147483647,
            $uniqueId,
        );
    }

    // ==========================================
    // FECHAS DE GENERACION Y EXPIRACION
    // ==========================================

    public function testGeneratesCorrectGenerationTime(): void
    {
        $xml = $this->parseXml(
            $this->request()->build(
                'wsfe',
                $this->fixedTime(),
            ),
        );

        self::assertSame(
            '2026-01-01T11:55:00+00:00',
            (string) $xml->header->generationTime,
        );
    }

    public function testGeneratesCorrectExpirationTime(): void
    {
        $xml = $this->parseXml(
            $this->request()->build(
                'wsfe',
                $this->fixedTime(),
            ),
        );

        self::assertSame(
            '2026-01-01T12:05:00+00:00',
            (string) $xml->header->expirationTime,
        );
    }

    public function testRequestHasTenMinuteTimeWindow(): void
    {
        $xml = $this->parseXml(
            $this->request()->build(
                'wsfe',
                $this->fixedTime(),
            ),
        );

        $generation = new DateTimeImmutable(
            (string) $xml->header->generationTime,
        );

        $expiration = new DateTimeImmutable(
            (string) $xml->header->expirationTime,
        );

        self::assertSame(
            600,
            $expiration->getTimestamp()
                - $generation->getTimestamp(),
        );
    }

    public function testGenerationTimePrecedesCurrentTime(): void
    {
        $now = $this->fixedTime();

        $xml = $this->parseXml(
            $this->request()->build('wsfe', $now),
        );

        $generation = new DateTimeImmutable(
            (string) $xml->header->generationTime,
        );

        self::assertLessThan(
            $now->getTimestamp(),
            $generation->getTimestamp(),
        );

        self::assertSame(
            300,
            $now->getTimestamp()
                - $generation->getTimestamp(),
        );
    }

    public function testExpirationTimeFollowsCurrentTime(): void
    {
        $now = $this->fixedTime();

        $xml = $this->parseXml(
            $this->request()->build('wsfe', $now),
        );

        $expiration = new DateTimeImmutable(
            (string) $xml->header->expirationTime,
        );

        self::assertGreaterThan(
            $now->getTimestamp(),
            $expiration->getTimestamp(),
        );

        self::assertSame(
            300,
            $expiration->getTimestamp()
                - $now->getTimestamp(),
        );
    }

    // ==========================================
    // ZONAS HORARIAS
    // ==========================================

    #[DataProvider('timezoneProvider')]
    public function testConvertsDatesToUtc(
        string $datetime,
    ): void {
        $xml = $this->parseXml(
            $this->request()->build(
                'wsfe',
                new DateTimeImmutable($datetime),
            ),
        );

        self::assertSame(
            '2026-01-01T11:55:00+00:00',
            (string) $xml->header->generationTime,
        );

        self::assertSame(
            '2026-01-01T12:05:00+00:00',
            (string) $xml->header->expirationTime,
        );
    }

    public static function timezoneProvider(): array
    {
        return [
            'utc' => [
                '2026-01-01T12:00:00+00:00',
            ],

            'argentina' => [
                '2026-01-01T09:00:00-03:00',
            ],

            'positive offset' => [
                '2026-01-01T15:00:00+03:00',
            ],

            'negative offset' => [
                '2026-01-01T07:00:00-05:00',
            ],
        ];
    }

    // ==========================================
    // CAMBIOS DE FECHA
    // ==========================================

    public function testHandlesGenerationAcrossMidnight(): void
    {
        $xml = $this->parseXml(
            $this->request()->build(
                'wsfe',
                new DateTimeImmutable(
                    '2026-01-01T00:02:00+00:00',
                ),
            ),
        );

        self::assertSame(
            '2025-12-31T23:57:00+00:00',
            (string) $xml->header->generationTime,
        );

        self::assertSame(
            '2026-01-01T00:07:00+00:00',
            (string) $xml->header->expirationTime,
        );
    }

    public function testHandlesExpirationAcrossMidnight(): void
    {
        $xml = $this->parseXml(
            $this->request()->build(
                'wsfe',
                new DateTimeImmutable(
                    '2026-12-31T23:58:00+00:00',
                ),
            ),
        );

        self::assertSame(
            '2026-12-31T23:53:00+00:00',
            (string) $xml->header->generationTime,
        );

        self::assertSame(
            '2027-01-01T00:03:00+00:00',
            (string) $xml->header->expirationTime,
        );
    }

    // ==========================================
    // FECHA ACTUAL
    // ==========================================

    public function testUsesCurrentTimeByDefault(): void
    {
        $before = time();

        $xml = $this->parseXml(
            $this->request()->build('wsfe'),
        );

        $after = time();

        $generation = new DateTimeImmutable(
            (string) $xml->header->generationTime,
        );

        $expiration = new DateTimeImmutable(
            (string) $xml->header->expirationTime,
        );

        self::assertGreaterThanOrEqual(
            $before - 300,
            $generation->getTimestamp(),
        );

        self::assertLessThanOrEqual(
            $after - 300,
            $generation->getTimestamp(),
        );

        self::assertGreaterThanOrEqual(
            $before + 300,
            $expiration->getTimestamp(),
        );

        self::assertLessThanOrEqual(
            $after + 300,
            $expiration->getTimestamp(),
        );
    }
}
