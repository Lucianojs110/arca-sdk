<?php

declare(strict_types=1);

namespace Webso\Arca\Tests\Billing;

use PHPUnit\Framework\TestCase;
use Webso\Arca\Billing\VoucherQr;
use Webso\Arca\Exceptions\ValidationException;

final class VoucherQrTest extends TestCase
{
    private function voucher(): array
    {
        return [
            'CbteFch' => '20261220',
            'PtoVta' => 1,
            'CbteTipo' => 6,
            'CbteDesde' => 15,
            'CbteHasta' => 15,
            'ImpTotal' => 1210.00,
            'MonId' => 'PES',
            'MonCotiz' => 1,
            'DocTipo' => 99,
            'DocNro' => 0,
            'Resultado' => 'A',
            'EmisionTipo' => 'CAE',
            'CodAutorizacion' => '76123456789012',
        ];
    }

    private function qr(): VoucherQr
    {
        return new VoucherQr('20123456786');
    }

    public function testGeneratesFiscalData(): void
    {
        self::assertSame([
            'ver' => 1,
            'fecha' => '2026-12-20',
            'cuit' => 20123456786,
            'ptoVta' => 1,
            'tipoCmp' => 6,
            'nroCmp' => 15,
            'importe' => 1210.0,
            'moneda' => 'PES',
            'ctz' => 1.0,
            'tipoDocRec' => 99,
            'nroDocRec' => 0,
            'tipoCodAut' => 'E',
            'codAut' => 76123456789012,
        ], $this->qr()->getData($this->voucher()));
    }

    public function testGeneratesFiscalUrl(): void
    {
        $qr = $this->qr();

        $voucher = $this->voucher();

        $url = $qr->getUrl($voucher);

        self::assertStringStartsWith(
            'https://www.arca.gob.ar/fe/qr/?p=',
            $url,
        );

        parse_str(
            (string) parse_url($url, PHP_URL_QUERY),
            $query,
        );

        self::assertSame(
            $qr->getBase64($voucher),
            $query['p'],
        );

        $json = base64_decode($query['p'], true);

        self::assertSame(
            $qr->getJson($voucher),
            $json,
        );

        self::assertSame(
            $qr->getData($voucher),
            json_decode($json, true, 512, JSON_THROW_ON_ERROR),
        );
    }

    public function testRejectsInvalidCuit(): void
    {
        $this->expectException(ValidationException::class);

        $this->expectExceptionCode(
            ValidationException::INVALID_DOCUMENT,
        );

        new VoucherQr('123456');
    }

    public function testRejectsUnauthorizedVoucher(): void
    {
        $voucher = $this->voucher();

        $voucher['Resultado'] = 'R';

        $this->expectException(ValidationException::class);

        $this->expectExceptionCode(
            ValidationException::INVALID_QR_DATA,
        );

        $this->qr()->getUrl($voucher);
    }

    public function testRejectsInvalidCae(): void
    {
        $voucher = $this->voucher();

        $voucher['CodAutorizacion'] = '123456';

        $this->expectException(ValidationException::class);

        $this->expectExceptionCode(
            ValidationException::INVALID_QR_DATA,
        );

        $this->qr()->getData($voucher);
    }

    public function testRejectsInvalidDate(): void
    {
        $voucher = $this->voucher();

        $voucher['CbteFch'] = '20260230';

        $this->expectException(ValidationException::class);

        $this->expectExceptionCode(
            ValidationException::INVALID_DATE,
        );

        $this->qr()->getData($voucher);
    }

    public function testRejectsInvalidPesoExchangeRate(): void
    {
        $voucher = $this->voucher();

        $voucher['MonCotiz'] = 2;

        $this->expectException(ValidationException::class);

        $this->expectExceptionCode(
            ValidationException::INVALID_EXCHANGE_RATE,
        );

        $this->qr()->getData($voucher);
    }
}
