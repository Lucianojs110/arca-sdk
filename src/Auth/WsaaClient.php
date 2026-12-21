<?php

declare(strict_types=1);

namespace Webso\Arca\Auth;

use DateTimeImmutable;
use DOMDocument;
use DOMXPath;
use SoapFault;
use Webso\Arca\Configuration\ArcaConfig;
use Webso\Arca\Configuration\ServiceEndpoints;
use Webso\Arca\Exceptions\AuthenticationException;
use Webso\Arca\Exceptions\ConnectionException;
use Webso\Arca\Transport\SoapClientFactory;
use Webso\Arca\Contracts\WsaaClientInterface;
use Webso\Arca\Contracts\SoapClientFactoryInterface;

final readonly class WsaaClient implements WsaaClientInterface
{
    private ServiceEndpoints $endpoints;

    private SoapClientFactoryInterface $soapFactory;

    private LoginTicketRequest $ticketRequest;

    private CmsSigner $cmsSigner;

    public function __construct(
        ArcaConfig $config,
        ?SoapClientFactoryInterface $soapFactory = null,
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

        // ==========================================
        // CREAR CLIENTE SOAP
        // ==========================================

        try {
            $client = $this->soapFactory->create(
                $this->endpoints->wsaaWsdl(),
                $this->endpoints->wsaa(),
            );
        } catch (SoapFault $exception) {
            throw new ConnectionException(
                'No se pudo establecer la conexión con WSAA.',
                ConnectionException::SOAP_CLIENT_FAILED,
                $exception,
            );
        }

        // ==========================================
        // SOLICITAR TICKET DE ACCESO
        // ==========================================

        try {
            $response = $client->__soapCall(
                'loginCms',
                [
                    [
                        'in0' => $cms,
                    ],
                ],
            );
        } catch (SoapFault $exception) {
            $this->handleSoapFault($exception);
        }

        // ==========================================
        // VALIDAR RESPUESTA
        // ==========================================

        if (
            !is_object($response)
            || !isset($response->loginCmsReturn)
            || !is_string($response->loginCmsReturn)
            || trim($response->loginCmsReturn) === ''
        ) {
            throw new AuthenticationException(
                'WSAA devolvió una respuesta inválida o vacía.',
                AuthenticationException::INVALID_RESPONSE,
            );
        }

        return $this->parseResponse(
            $response->loginCmsReturn
        );
    }

    // ==========================================
    // PROCESAR ERRORES SOAP
    // ==========================================

    private function handleSoapFault(
        SoapFault $exception,
    ): never {

        $faultCode = (string) (
            $exception->faultcode ?? 'unknown'
        );

        $normalizedCode = strtolower($faultCode);

        $faultMessage = $exception->getMessage();

        // ==========================================
        // ERRORES DE CONEXIÓN
        // ==========================================

        if (
            in_array(
                $normalizedCode,
                ['http', 'wsdl'],
                true,
            )
        ) {
            throw new ConnectionException(
                sprintf(
                    'Error de comunicación con WSAA. Código: %s.',
                    $faultCode,
                ),
                ConnectionException::REQUEST_FAILED,
                $exception,
            );
        }

        // ==========================================
        // TICKET DE ACCESO YA EXISTENTE
        // ==========================================

        if (
            str_contains(
                $normalizedCode,
                'coe.alreadyauthenticated',
            )
        ) {
            throw new AuthenticationException(
                sprintf(
                    'WSAA informa que ya existe un ticket de acceso vigente. '
                        . 'Código WSAA: %s. %s',
                    $faultCode,
                    $faultMessage,
                ),
                AuthenticationException::ALREADY_AUTHENTICATED,
                $exception,
            );
        }

        // ==========================================
        // SERVICIO NO AUTORIZADO
        // ==========================================

        if (
            str_contains(
                $normalizedCode,
                'coe.notauthorized',
            )
        ) {
            throw new AuthenticationException(
                sprintf(
                    'El certificado no está autorizado '
                        . 'para acceder al servicio solicitado. '
                        . 'Código WSAA: %s. %s',
                    $faultCode,
                    $faultMessage,
                ),
                AuthenticationException::SERVICE_NOT_AUTHORIZED,
                $exception,
            );
        }

        // ==========================================
        // ERROR GENERAL DE AUTENTICACIÓN
        // ==========================================

        throw new AuthenticationException(
            sprintf(
                'Error de autenticación WSAA. Código: %s. %s',
                $faultCode,
                $faultMessage,
            ),
            AuthenticationException::LOGIN_FAILED,
            $exception,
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
                throw new AuthenticationException(
                    'No se pudo interpretar el XML devuelto por WSAA.',
                    AuthenticationException::INVALID_RESPONSE,
                );
            }

            if ($document->doctype !== null) {
                throw new AuthenticationException(
                    'La respuesta WSAA contiene una declaración DTD no permitida.',
                    AuthenticationException::INVALID_RESPONSE,
                );
            }

            $root = $document->documentElement;

            if (
                $root === null
                || $root->nodeName !== 'loginTicketResponse'
            ) {
                throw new AuthenticationException(
                    'La respuesta WSAA no contiene un ticket de acceso válido.',
                    AuthenticationException::INVALID_ACCESS_TICKET,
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

            $generationDate = $this->parseDate(
                $generationTime,
                'generationTime',
            );

            $expirationDate = $this->parseDate(
                $expirationTime,
                'expirationTime',
            );

            // ==========================================
            // VALIDAR FECHAS DEL TICKET
            // ==========================================

            if ($expirationDate <= $generationDate) {
                throw new AuthenticationException(
                    'La fecha de expiración del ticket WSAA '
                        . 'debe ser posterior a su generación.',
                    AuthenticationException::INVALID_ACCESS_TICKET,
                );
            }

            if ($expirationDate <= new DateTimeImmutable('now')) {
                throw new AuthenticationException(
                    'WSAA devolvió un ticket de acceso vencido.',
                    AuthenticationException::EXPIRED_ACCESS_TICKET,
                );
            }

            // ==========================================
            // CREAR TICKET DE ACCESO
            // ==========================================

            return new AccessTicket(
                token: $token,
                sign: $sign,
                generationTime: $generationDate,
                expirationTime: $expirationDate,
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
            throw new AuthenticationException(
                sprintf(
                    'La respuesta WSAA no contiene un campo %s válido.',
                    $field,
                ),
                AuthenticationException::INVALID_ACCESS_TICKET,
            );
        }

        $value = trim(
            $nodes->item(0)?->textContent ?? ''
        );

        if ($value === '') {
            throw new AuthenticationException(
                sprintf(
                    'El campo %s de la respuesta WSAA está vacío.',
                    $field,
                ),
                AuthenticationException::INVALID_ACCESS_TICKET,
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
            throw new AuthenticationException(
                sprintf(
                    'El campo %s contiene una fecha inválida.',
                    $field,
                ),
                AuthenticationException::INVALID_ACCESS_TICKET,
            );
        }

        try {
            $date = new DateTimeImmutable($value);
        } catch (\Exception $exception) {
            throw new AuthenticationException(
                sprintf(
                    'No se pudo interpretar la fecha %s del ticket WSAA.',
                    $field,
                ),
                AuthenticationException::INVALID_ACCESS_TICKET,
                $exception,
            );
        }

        $errors = DateTimeImmutable::getLastErrors();

        if (
            $errors !== false
            && (
                $errors['warning_count'] > 0
                || $errors['error_count'] > 0
            )
        ) {
            throw new AuthenticationException(
                sprintf(
                    'El campo %s contiene una fecha inválida.',
                    $field,
                ),
                AuthenticationException::INVALID_ACCESS_TICKET,
            );
        }

        return $date;
    }
}
