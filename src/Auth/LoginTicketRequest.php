<?php

declare(strict_types=1);

namespace Webso\Arca\Auth;

use DateTimeImmutable;
use DateTimeZone;
use DOMDocument;
use Webso\Arca\Exceptions\AuthenticationException;

final class LoginTicketRequest
{
    private const VERSION = '1.0';

    private const TIME_TOLERANCE_MINUTES = 5;

    // ==========================================
    // GENERAR SOLICITUD DE ACCESO
    // ==========================================

    public function build(
        string $service,
        ?DateTimeImmutable $now = null,
    ): string {

        $service = trim($service);

        $this->validateService($service);

        $now = ($now ?? new DateTimeImmutable('now'))
            ->setTimezone(new DateTimeZone('UTC'));

        // ==========================================
        // FECHAS DE LA SOLICITUD
        // ==========================================

        $generationTime = $now->modify(
            '-' . self::TIME_TOLERANCE_MINUTES . ' minutes'
        );

        $expirationTime = $now->modify(
            '+' . self::TIME_TOLERANCE_MINUTES . ' minutes'
        );

        // ==========================================
        // CREAR DOCUMENTO XML
        // ==========================================

        $document = new DOMDocument('1.0', 'UTF-8');

        $document->formatOutput = false;

        // ==========================================
        // NODO PRINCIPAL
        // ==========================================

        $request = $document->createElement(
            'loginTicketRequest'
        );

        $request->setAttribute(
            'version',
            self::VERSION
        );

        $document->appendChild($request);

        // ==========================================
        // ENCABEZADO
        // ==========================================

        $header = $document->createElement('header');

        $request->appendChild($header);

        // ==========================================
        // IDENTIFICADOR DE LA SOLICITUD
        // ==========================================

        $header->appendChild(
            $document->createElement(
                'uniqueId',
                (string) $this->generateUniqueId()
            )
        );

        // ==========================================
        // FECHA DE GENERACIÓN
        // ==========================================

        $header->appendChild(
            $document->createElement(
                'generationTime',
                $generationTime->format(DATE_ATOM)
            )
        );

        // ==========================================
        // FECHA DE EXPIRACIÓN
        // ==========================================

        $header->appendChild(
            $document->createElement(
                'expirationTime',
                $expirationTime->format(DATE_ATOM)
            )
        );

        // ==========================================
        // SERVICIO SOLICITADO
        // ==========================================

        $serviceElement = $document->createElement(
            'service'
        );

        $serviceElement->appendChild(
            $document->createTextNode($service)
        );

        $request->appendChild($serviceElement);

        // ==========================================
        // GENERAR XML FINAL
        // ==========================================

        $xml = $document->saveXML();

        if ($xml === false) {
            throw new AuthenticationException(
                'No se pudo generar la solicitud '
                    . 'de acceso a WSAA.',
                AuthenticationException::TRA_GENERATION_FAILED,
            );
        }

        return $xml;
    }

    // ==========================================
    // GENERAR IDENTIFICADOR
    // ==========================================

    private function generateUniqueId(): int
    {
        try {
            return random_int(1, 2147483647);
        } catch (\Random\RandomException $e) {
            throw new AuthenticationException(
                'No se pudo generar el identificador '
                    . 'de la solicitud de acceso.',
                AuthenticationException::TRA_GENERATION_FAILED,
                $e,
            );
        }
    }

    // ==========================================
    // VALIDAR SERVICIO
    // ==========================================

    private function validateService(
        string $service
    ): void {

        if (!preg_match(
            '/\A[A-Za-z][A-Za-z0-9_-]{2,31}\z/',
            $service
        )) {
            throw new AuthenticationException(
                'El identificador del servicio web '
                    . 'no tiene un formato válido.',
                AuthenticationException::INVALID_SERVICE,
            );
        }
    }
}
