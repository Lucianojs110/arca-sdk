<?php

declare(strict_types=1);

namespace Webso\Arca\Billing;

use RuntimeException;
use SoapClient;
use SoapFault;
use Webso\Arca\Auth\TicketManager;
use Webso\Arca\Configuration\ArcaConfig;
use Webso\Arca\Configuration\ServiceEndpoints;
use Webso\Arca\Transport\SoapClientFactory;

final class WsfeConnection
{
    private readonly ArcaConfig $config;

    private readonly TicketManager $ticketManager;

    private readonly SoapClientFactory $soapFactory;

    private readonly ServiceEndpoints $endpoints;

    private ?SoapClient $soap = null;

    // ==========================================
    // CONSTRUCTOR
    // ==========================================

    public function __construct(
        ArcaConfig $config,
        TicketManager $ticketManager,
        ?SoapClientFactory $soapFactory = null,
    ) {
        $this->config = $config;

        $this->ticketManager = $ticketManager;

        $this->soapFactory = $soapFactory
            ?? new SoapClientFactory();

        $this->endpoints = new ServiceEndpoints($config);
    }

    // ==========================================
    // CLIENTE SOAP
    // ==========================================

    private function soap(): SoapClient
    {
        return $this->soap ??= $this->soapFactory->create(
            $this->endpoints->wsfeWsdl(),
            $this->endpoints->wsfe(),
        );
    }

    // ==========================================
    // AUTENTICACIÓN
    // ==========================================

    private function auth(): array
    {
        $ticket = $this->ticketManager->getTicket('wsfe');

        return [
            'Token' => $ticket->token(),
            'Sign' => $ticket->sign(),
            'Cuit' => $this->config->cuit,
        ];
    }

    // ==========================================
    // EJECUTAR OPERACIÓN SOAP
    // ==========================================

    public function call(
        string $method,
        array $parameters = [],
        array $allowedErrorCodes = [],
    ): object {
        try {
            $response = $this->soap()->__soapCall(
                $method,
                [$parameters],
            );
        } catch (SoapFault $e) {
            throw new RuntimeException(
                "Error SOAP de WSFE en {$method}. "
                    . "Código: {$e->faultcode}.",
                0,
                $e,
            );
        }

        $resultProperty = $method . 'Result';

        if (
            !is_object($response)
            || !isset($response->{$resultProperty})
            || !is_object($response->{$resultProperty})
        ) {
            throw new RuntimeException(
                "Respuesta inválida de WSFE en {$method}."
            );
        }

        $result = $response->{$resultProperty};

        $this->checkErrors(
            $result,
            $method,
            $allowedErrorCodes,
        );

        return $result;
    }

    // ==========================================
    // EJECUTAR OPERACIÓN AUTENTICADA
    // ==========================================

    public function authenticatedCall(
        string $method,
        array $parameters = [],
        array $allowedErrorCodes = [],
    ): object {
        return $this->call(
            method: $method,
            parameters: [
                'Auth' => $this->auth(),
            ] + $parameters,
            allowedErrorCodes: $allowedErrorCodes,
        );
    }

    // ==========================================
    // OBTENER ERRORES DE ARCA
    // ==========================================

    public function errors(object $result): array
    {
        $errors = $this->normalizeList(
            $result->Errors->Err ?? null
        );

        return $this->toArray($errors);
    }

    // ==========================================
    // OBTENER EVENTOS DE ARCA
    // ==========================================

    public function events(object $result): array
    {
        $events = $this->normalizeList(
            $result->Events->Evt ?? null
        );

        return $this->toArray($events);
    }

    // ==========================================
    // COMPROBAR CÓDIGO DE ERROR
    // ==========================================

    public function hasErrorCode(
        object $result,
        int $code,
    ): bool {
        foreach ($this->errors($result) as $error) {
            if (
                isset($error['Code'])
                && (string) $error['Code'] === (string) $code
            ) {
                return true;
            }
        }

        return false;
    }

    // ==========================================
    // CONTROLAR ERRORES DE ARCA
    // ==========================================

    private function checkErrors(
        object $result,
        string $method,
        array $allowedErrorCodes = [],
    ): void {
        $messages = [];

        $allowedCodes = array_map(
            'strval',
            $allowedErrorCodes,
        );

        foreach ($this->errors($result) as $error) {
            $code = (string) ($error['Code'] ?? 'UNKNOWN');

            if (in_array($code, $allowedCodes, true)) {
                continue;
            }

            $message = $error['Msg']
                ?? 'Error desconocido.';

            $messages[] = "[{$code}] {$message}";
        }

        if ($messages === []) {
            return;
        }

        throw new RuntimeException(
            "Error de ARCA en {$method}: "
                . implode(' | ', $messages)
        );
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

        throw new RuntimeException(
            'Formato de lista SOAP inválido.'
        );
    }

    // ==========================================
    // CONVERTIR RESPUESTAS A ARRAYS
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
    // INFORMACIÓN DE DEPURACIÓN
    // ==========================================

    public function __debugInfo(): array
    {
        return [
            'environment' => $this->config->environment(),
            'endpoint' => $this->endpoints->wsfe(),
            'soap_initialized' => $this->soap !== null,
        ];
    }
}
