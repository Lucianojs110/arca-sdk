<?php

declare(strict_types=1);

namespace Webso\Arca\Padron;

use SensitiveParameter;
use SoapClient;
use SoapFault;
use Webso\Arca\Auth\TicketManager;
use Webso\Arca\Configuration\ArcaConfig;
use Webso\Arca\Configuration\ServiceEndpoints;
use Webso\Arca\Exceptions\ConnectionException;
use Webso\Arca\Exceptions\WebServiceException;
use Webso\Arca\Transport\SoapClientFactory;
use Webso\Arca\Contracts\SoapClientFactoryInterface;

final class PadronConnection
{
    private const SERVICE = 'ws_sr_constancia_inscripcion';

    private readonly ArcaConfig $config;

    private readonly TicketManager $ticketManager;

    private readonly SoapClientFactoryInterface $soapFactory;

    private readonly ServiceEndpoints $endpoints;

    private ?SoapClient $soap = null;

    // ==========================================
    // CONSTRUCTOR
    // ==========================================

    public function __construct(
        ArcaConfig $config,
        TicketManager $ticketManager,
        ?SoapClientFactoryInterface $soapFactory = null,
    ) {
        $this->config = $config;

        $this->ticketManager = $ticketManager;

        $this->soapFactory = $soapFactory
            ?? new SoapClientFactory();

        $this->endpoints = new ServiceEndpoints(
            $config,
        );
    }

    // ==========================================
    // CLIENTE SOAP
    // ==========================================

    private function soap(): SoapClient
    {
        return $this->soap ??=
            $this->soapFactory->create(
                $this->endpoints->padronWsdl(),
                $this->endpoints->padron(),
            );
    }

    // ==========================================
    // AUTENTICACIÓN
    // ==========================================

    private function auth(): array
    {
        $ticket = $this->ticketManager->getTicket(
            self::SERVICE,
        );

        return [
            'token' => $ticket->token(),

            'sign' => $ticket->sign(),

            'cuitRepresentada' => $this->config->cuit,
        ];
    }

    // ==========================================
    // EJECUTAR SOLICITUD SOAP
    // ==========================================

    public function call(
        string $method,
        #[SensitiveParameter]
        array $parameters = [],
    ): object {

        $client = $this->soap();

        try {
            $response = $client->__soapCall(
                $method,
                [$parameters],
            );
        } catch (SoapFault $exception) {
            $this->handleSoapFault(
                $method,
                $exception,
            );
        }

        if (!is_object($response)) {
            throw new WebServiceException(
                message: "Respuesta inválida del padrón en {$method}.",
                service: self::SERVICE,
                operation: $method,
            );
        }

        return $response;
    }

    // ==========================================
    // EJECUTAR SOLICITUD AUTENTICADA
    // ==========================================

    public function authenticatedCall(
        string $method,
        #[SensitiveParameter]
        array $parameters = [],
    ): object {

        return $this->call(
            method: $method,
            parameters: $this->auth() + $parameters,
        );
    }

    // ==========================================
    // PROCESAR ERRORES SOAP
    // ==========================================

    private function handleSoapFault(
        string $method,
        SoapFault $exception,
    ): never {

        $this->soap = null;

        $faultCode = (string) $exception->faultcode;

        $faultMessage = $exception->getMessage();

        $normalizedCode = strtolower($faultCode);

        if (
            str_contains($normalizedCode, 'http')
            || str_contains($normalizedCode, 'wsdl')
        ) {
            throw new ConnectionException(
                "Error de comunicación con el padrón en {$method}.",
                ConnectionException::REQUEST_FAILED,
                $exception,
            );
        }

        throw new WebServiceException(
            message: "Error del padrón en {$method}: {$faultMessage}",
            service: self::SERVICE,
            operation: $method,
            errors: [
                [
                    'Code' => $faultCode,
                    'Msg' => $faultMessage,
                ],
            ],
            previous: $exception,
        );
    }

    // ==========================================
    // CONVERTIR RESPUESTA A ARRAY
    // ==========================================

    public function toArray(mixed $value): mixed
    {
        if (is_object($value)) {
            $value = get_object_vars($value);
        }

        if (is_array($value)) {
            foreach ($value as $key => $item) {
                $value[$key] = $this->toArray($item);
            }
        }

        return $value;
    }

    // ==========================================
    // NORMALIZAR LISTAS SOAP
    // ==========================================

    public function normalizeList(mixed $value): array
    {
        if ($value === null) {
            return [];
        }

        if (is_array($value)) {
            return array_values($value);
        }

        if (is_object($value)) {
            return [$value];
        }

        throw new WebServiceException(
            message: 'El padrón devolvió una lista inválida.',
            service: self::SERVICE,
            operation: 'normalizeList',
        );
    }

    // ==========================================
    // INFORMACIÓN DE DEPURACIÓN
    // ==========================================

    public function __debugInfo(): array
    {
        return [
            'service' => self::SERVICE,

            'environment' => $this->config->environment(),

            'endpoint' => $this->endpoints->padron(),

            'soap_initialized' => $this->soap !== null,
        ];
    }
}
