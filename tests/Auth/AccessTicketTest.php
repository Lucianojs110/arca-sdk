<?php

declare(strict_types=1);

namespace Webso\Arca\Tests\Auth;

use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Webso\Arca\Auth\AccessTicket;
use Webso\Arca\Exceptions\AuthenticationException;
use Webso\Arca\Exceptions\ValidationException;

final class AccessTicketTest extends TestCase
{
    private function ticket(): AccessTicket
    {
        return new AccessTicket(
            token: 'test-token',
            sign: 'test-sign',
            generationTime: new DateTimeImmutable(
                '2026-01-01T10:00:00+00:00',
            ),
            expirationTime: new DateTimeImmutable(
                '2026-01-01T22:00:00+00:00',
            ),
        );
    }

    // ==========================================
    // CREACION DEL TICKET
    // ==========================================

    public function testCreatesAccessTicket(): void
    {
        $ticket = $this->ticket();

        self::assertSame('test-token', $ticket->token());
        self::assertSame('test-sign', $ticket->sign());

        self::assertSame(
            '2026-01-01T10:00:00+00:00',
            $ticket->generationTime->format(DATE_ATOM),
        );

        self::assertSame(
            '2026-01-01T22:00:00+00:00',
            $ticket->expirationTime->format(DATE_ATOM),
        );
    }

    // ==========================================
    // VALIDACION DE CREDENCIALES
    // ==========================================

    #[DataProvider('invalidCredentialsProvider')]
    public function testRejectsEmptyCredentials(
        string $token,
        string $sign,
    ): void {
        $this->expectException(
            AuthenticationException::class,
        );

        $this->expectExceptionCode(
            AuthenticationException::INVALID_ACCESS_TICKET,
        );

        new AccessTicket(
            token: $token,
            sign: $sign,
            generationTime: new DateTimeImmutable(
                '2026-01-01T10:00:00+00:00',
            ),
            expirationTime: new DateTimeImmutable(
                '2026-01-01T22:00:00+00:00',
            ),
        );
    }

    public static function invalidCredentialsProvider(): array
    {
        return [
            'empty token' => ['', 'test-sign'],
            'empty sign' => ['test-token', ''],
            'empty credentials' => ['', ''],
            'whitespace token' => ['   ', 'test-sign'],
            'whitespace sign' => ['test-token', '   '],
        ];
    }

    // ==========================================
    // VALIDACION DE FECHAS
    // ==========================================

    #[DataProvider('invalidExpirationProvider')]
    public function testRejectsInvalidExpirationTime(
        string $expiration,
    ): void {
        $this->expectException(
            AuthenticationException::class,
        );

        $this->expectExceptionCode(
            AuthenticationException::INVALID_ACCESS_TICKET,
        );

        new AccessTicket(
            token: 'test-token',
            sign: 'test-sign',
            generationTime: new DateTimeImmutable(
                '2026-01-01T10:00:00+00:00',
            ),
            expirationTime: new DateTimeImmutable(
                $expiration,
            ),
        );
    }

    public static function invalidExpirationProvider(): array
    {
        return [
            'same time' => [
                '2026-01-01T10:00:00+00:00',
            ],
            'before generation' => [
                '2026-01-01T09:59:59+00:00',
            ],
        ];
    }

    // ==========================================
    // VENCIMIENTO
    // ==========================================

    #[DataProvider('expirationProvider')]
    public function testDeterminesExpiration(
        string $now,
        bool $expected,
    ): void {
        self::assertSame(
            $expected,
            $this->ticket()->isExpired(
                new DateTimeImmutable($now),
            ),
        );
    }

    public static function expirationProvider(): array
    {
        return [
            'before expiration' => [
                '2026-01-01T21:59:59+00:00',
                false,
            ],
            'exact expiration' => [
                '2026-01-01T22:00:00+00:00',
                true,
            ],
            'after expiration' => [
                '2026-01-01T22:00:01+00:00',
                true,
            ],
            'before generation' => [
                '2026-01-01T09:00:00+00:00',
                false,
            ],
        ];
    }

    // ==========================================
    // VIGENCIA
    // ==========================================

    #[DataProvider('validityProvider')]
    public function testDeterminesValidity(
        string $now,
        int $marginSeconds,
        bool $expected,
    ): void {
        self::assertSame(
            $expected,
            $this->ticket()->isValid(
                marginSeconds: $marginSeconds,
                now: new DateTimeImmutable($now),
            ),
        );
    }

    public static function validityProvider(): array
    {
        return [
            'within clock skew' => [
                '2026-01-01T09:59:59+00:00',
                60,
                true,
            ],
            'exact clock skew limit' => [
                '2026-01-01T09:59:00+00:00',
                60,
                true,
            ],
            'outside clock skew limit' => [
                '2026-01-01T09:58:59+00:00',
                60,
                false,
            ],
            'exact generation' => [
                '2026-01-01T10:00:00+00:00',
                60,
                true,
            ],
            'valid ticket' => [
                '2026-01-01T12:00:00+00:00',
                60,
                true,
            ],
            'before security margin' => [
                '2026-01-01T21:58:59+00:00',
                60,
                true,
            ],
            'exact security margin' => [
                '2026-01-01T21:59:00+00:00',
                60,
                false,
            ],
            'inside security margin' => [
                '2026-01-01T21:59:30+00:00',
                60,
                false,
            ],
            'exact expiration' => [
                '2026-01-01T22:00:00+00:00',
                60,
                false,
            ],
            'expired ticket' => [
                '2026-01-01T23:00:00+00:00',
                60,
                false,
            ],
            'zero margin before expiration' => [
                '2026-01-01T21:59:59+00:00',
                0,
                true,
            ],
            'zero margin at expiration' => [
                '2026-01-01T22:00:00+00:00',
                0,
                false,
            ],
            'margin exceeds lifetime' => [
                '2026-01-01T10:00:00+00:00',
                50000,
                false,
            ],
        ];
    }

    public function testRejectsNegativeSecurityMargin(): void
    {
        $this->expectException(
            ValidationException::class,
        );

        $this->expectExceptionCode(
            ValidationException::INVALID_FIELD,
        );

        $this->ticket()->isValid(
            marginSeconds: -1,
            now: new DateTimeImmutable(
                '2026-01-01T12:00:00+00:00',
            ),
        );
    }

    public function testUsesDefaultSecurityMargin(): void
    {
        $ticket = $this->ticket();

        self::assertTrue(
            $ticket->isValid(
                now: new DateTimeImmutable(
                    '2026-01-01T21:58:59+00:00',
                ),
            ),
        );

        self::assertFalse(
            $ticket->isValid(
                now: new DateTimeImmutable(
                    '2026-01-01T21:59:00+00:00',
                ),
            ),
        );
    }

    // ==========================================
    // SEGUNDOS RESTANTES
    // ==========================================

    #[DataProvider('remainingSecondsProvider')]
    public function testCalculatesRemainingSeconds(
        string $now,
        int $expected,
    ): void {
        self::assertSame(
            $expected,
            $this->ticket()->remainingSeconds(
                new DateTimeImmutable($now),
            ),
        );
    }

    public static function remainingSecondsProvider(): array
    {
        return [
            'full lifetime' => [
                '2026-01-01T10:00:00+00:00',
                43200,
            ],
            'one hour' => [
                '2026-01-01T21:00:00+00:00',
                3600,
            ],
            'one minute' => [
                '2026-01-01T21:59:00+00:00',
                60,
            ],
            'one second' => [
                '2026-01-01T21:59:59+00:00',
                1,
            ],
            'exact expiration' => [
                '2026-01-01T22:00:00+00:00',
                0,
            ],
            'after expiration' => [
                '2026-01-01T23:00:00+00:00',
                0,
            ],
        ];
    }

    // ==========================================
    // ZONAS HORARIAS
    // ==========================================

    public function testHandlesDifferentTimezones(): void
    {
        $ticket = $this->ticket();

        $now = new DateTimeImmutable(
            '2026-01-01T18:00:00-03:00',
        );

        self::assertFalse($ticket->isExpired($now));
        self::assertTrue($ticket->isValid(now: $now));
        self::assertSame(3600, $ticket->remainingSeconds($now));
    }

    // ==========================================
    // FECHA ACTUAL
    // ==========================================

    public function testUsesCurrentTimeByDefault(): void
    {
        $now = new DateTimeImmutable();

        $ticket = new AccessTicket(
            token: 'test-token',
            sign: 'test-sign',
            generationTime: $now->modify('-1 hour'),
            expirationTime: $now->modify('+1 hour'),
        );

        self::assertFalse($ticket->isExpired());
        self::assertTrue($ticket->isValid());

        self::assertGreaterThan(
            0,
            $ticket->remainingSeconds(),
        );
    }

    public function testDetectsExpiredTicketUsingCurrentTime(): void
    {
        $now = new DateTimeImmutable();

        $ticket = new AccessTicket(
            token: 'test-token',
            sign: 'test-sign',
            generationTime: $now->modify('-2 hours'),
            expirationTime: $now->modify('-1 hour'),
        );

        self::assertTrue($ticket->isExpired());
        self::assertFalse($ticket->isValid());
        self::assertSame(0, $ticket->remainingSeconds());
    }

    // ==========================================
    // SEGURIDAD
    // ==========================================

    public function testHidesCredentialsFromDebugInformation(): void
    {
        $ticket = $this->ticket();

        $debug = $ticket->__debugInfo();

        self::assertSame('[REDACTED]', $debug['token']);
        self::assertSame('[REDACTED]', $debug['sign']);

        self::assertNotContains('test-token', $debug);
        self::assertNotContains('test-sign', $debug);

        self::assertSame(
            '2026-01-01T10:00:00+00:00',
            $debug['generationTime'],
        );

        self::assertSame(
            '2026-01-01T22:00:00+00:00',
            $debug['expirationTime'],
        );

        self::assertIsBool($debug['expired']);
        self::assertIsInt($debug['remainingSeconds']);
    }

    public function testDoesNotExposeCredentialsInVarDump(): void
    {
        $ticket = $this->ticket();

        ob_start();

        try {
            var_dump($ticket);

            $output = (string) ob_get_contents();
        } finally {
            ob_end_clean();
        }

        self::assertStringNotContainsString(
            'test-token',
            $output,
        );

        self::assertStringNotContainsString(
            'test-sign',
            $output,
        );

        self::assertStringContainsString(
            '[REDACTED]',
            $output,
        );
    }
}
