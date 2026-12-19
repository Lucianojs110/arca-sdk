<?php

declare(strict_types=1);

namespace Webso\Arca\Auth;

use DateTimeImmutable;
use DOMDocument;
use DOMXPath;
use RuntimeException;
use SoapFault;
use Webso\Arca\Configuration\ArcaConfig;
use Webso\Arca\Configuration\ServiceEndpoints;
use Webso\Arca\Transport\SoapClientFactory;

final readonly class WsaaClient
{
    private ServiceEndpoints $endpoints;

    private SoapClientFactory $soapFactory;

    private LoginTicketRequest $ticketRequest;

    private CmsSigner $cmsSigner;

    public function __construct(
        ArcaConfig $config,
        ?SoapClientFactory $soapFactory = null,
    ) {
        $this->endpoints = new ServiceEndpoints($config);

        $this->soapFactory = $soapFactory
            ?? new SoapClientFactory();

        $this->ticketRequest = new LoginTicketRequest();

        $this->cmsSigner = new CmsSigner(
            new CertificateManager($config)
        );
    }

    // ==========================================
    // AUTENTICACIÓN
    // ==========================================

    public function login(string $service): AccessTicket
    {
        $xml = $this->ticketRequest->build($service);

        $cms = $this->cmsSigner->sign($xml);

        try {
            $client = $this->soapFactory->create(
                $this->endpoints->wsaaWsdl(),
                $this->endpoints->wsaa(),
            );

            $response = $client->__soapCall(
                'loginCms',
                [
                    [
                        'in0' => $cms,
                    ],
                ],
            );
        } catch (SoapFault $exception) {
            throw new RuntimeException(
                sprintf(
                    'Error de autenticación WSAA. Código: %s.',
                    $exception->faultcode ?? 'unknown',
                ),
            );
        }

        if (
            !is_object($response)
            || !isset($response->loginCmsReturn)
            || !is_string($response->loginCmsReturn)
            || trim($response->loginCmsReturn) === ''
        ) {
            throw new RuntimeException(
                'WSAA devolvió una respuesta inválida o vacía.'
            );
        }

        return $this->parseResponse(
            $response->loginCmsReturn
        );
    }

    // ==========================================
    // PROCESAR RESPUESTA XML
    // ==========================================

    private function parseResponse(
        #[\SensitiveParameter]
        string $xml,
    ): AccessTicket {
        $previous = libxml_use_internal_errors(true);

        try {
            $document = new DOMDocument();

            $document->resolveExternals = false;
            $document->substituteEntities = false;
            $document->validateOnParse = false;

            if (!$document->loadXML($xml, LIBXML_NONET)) {
                throw new RuntimeException(
                    'No se pudo interpretar el XML devuelto por WSAA.'
                );
            }

            if ($document->doctype !== null) {
                throw new RuntimeException(
                    'La respuesta WSAA contiene una declaración DTD no permitida.'
                );
            }

            $root = $document->documentElement;

            if (
                $root === null
                || $root->nodeName !== 'loginTicketResponse'
            ) {
                throw new RuntimeException(
                    'La respuesta WSAA no contiene un ticket de acceso válido.'
                );
            }

            $xpath = new DOMXPath($document);

            $token = $this->requiredValue(
                $xpath,
                '/loginTicketResponse/credentials/token',
                'token',
            );

            $sign = $this->requiredValue(
                $xpath,
                '/loginTicketResponse/credentials/sign',
                'sign',
            );

            $generationTime = $this->requiredValue(
                $xpath,
                '/loginTicketResponse/header/generationTime',
                'generationTime',
            );

            $expirationTime = $this->requiredValue(
                $xpath,
                '/loginTicketResponse/header/expirationTime',
                'expirationTime',
            );

            return new AccessTicket(
                token: $token,
                sign: $sign,
                generationTime: $this->parseDate(
                    $generationTime,
                    'generationTime',
                ),
                expirationTime: $this->parseDate(
                    $expirationTime,
                    'expirationTime',
                ),
            );
        } finally {
            libxml_clear_errors();

            libxml_use_internal_errors($previous);
        }
    }

    // ==========================================
    // OBTENER CAMPO XML OBLIGATORIO
    // ==========================================

    private function requiredValue(
        #[\SensitiveParameter]
        DOMXPath $xpath,
        string $expression,
        string $field,
    ): string {
        $nodes = $xpath->query($expression);

        if ($nodes === false || $nodes->length !== 1) {
            throw new RuntimeException(
                sprintf(
                    'La respuesta WSAA no contiene un campo %s válido.',
                    $field,
                ),
            );
        }

        $value = trim(
            $nodes->item(0)?->textContent ?? ''
        );

        if ($value === '') {
            throw new RuntimeException(
                sprintf(
                    'El campo %s de la respuesta WSAA está vacío.',
                    $field,
                ),
            );
        }

        return $value;
    }

    // ==========================================
    // PROCESAR FECHAS
    // ==========================================

    private function parseDate(
        string $value,
        string $field,
    ): DateTimeImmutable {
        if (
            !preg_match(
                '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}'
                    . '(?:\.\d+)?(?:Z|[+-]\d{2}:\d{2})$/D',
                $value,
            )
        ) {
            throw new RuntimeException(
                sprintf(
                    'El campo %s contiene una fecha inválida.',
                    $field,
                ),
            );
        }

        try {
            $date = new DateTimeImmutable($value);

            $errors = DateTimeImmutable::getLastErrors();

            if (
                $errors !== false
                && (
                    $errors['warning_count'] > 0
                    || $errors['error_count'] > 0
                )
            ) {
                throw new RuntimeException();
            }

            return $date;
        } catch (\Exception) {
            throw new RuntimeException(
                sprintf(
                    'No se pudo interpretar la fecha %s del ticket WSAA.',
                    $field,
                ),
            );
        }
    }
}
