<?php

declare(strict_types=1);

namespace Webso\Arca\Billing;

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

final class WsfeConnection
{
    private const SERVICE = 'wsfe';

    private const AUTHORIZATION_METHODS = [
        'FECAESolicitar',
        'FECAEASolicitar',
        'FECAEARegInformativo',
        'FECAEASinMovimientoInformar',
    ];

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
        $ticket = $this->ticketManager->getTicket(
            self::SERVICE
        );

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
        #[SensitiveParameter]
        array $parameters = [],
        array $allowedErrorCodes = [],
    ): object {

        // Inicializar el cliente antes de ejecutar la operación.
        // Si falla aquí, todavía no se envió la solicitud.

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

        // ==========================================
        // VALIDAR RESPUESTA
        // ==========================================

        $resultProperty = $method . 'Result';

        if (
            !is_object($response)
            || !isset($response->{$resultProperty})
            || !is_object($response->{$resultProperty})
        ) {
            $this->handleInvalidResponse($method);
        }

        $result = $response->{$resultProperty};

        try {
            $this->checkErrors(
                $result,
                $method,
                $allowedErrorCodes,
            );
        } catch (WebServiceException $exception) {

            // Una respuesta malformada después de una
            // autorización no garantiza que haya fallado.

            if (
                $this->isAuthorizationMethod($method)
                && $exception->getOperation() === 'normalizeList'
            ) {
                throw new ConnectionException(
                    "WSFE devolvió una respuesta malformada "
                        . "en {$method}. No se puede confirmar "
                        . 'el resultado de la operación.',
                    ConnectionException::UNCERTAIN_RESULT,
                    $exception,
                );
            }

            throw $exception;
        }

        return $result;
    }

    // ==========================================
    // EJECUTAR OPERACIÓN AUTENTICADA
    // ==========================================

    public function authenticatedCall(
        string $method,
        #[SensitiveParameter]
        array $parameters = [],
        array $allowedErrorCodes = [],
    ): object {

        // Obtener las credenciales antes de enviar la operación.

        $auth = $this->auth();

        return $this->call(
            method: $method,
            parameters: [
                'Auth' => $auth,
            ] + $parameters,
            allowedErrorCodes: $allowedErrorCodes,
        );
    }

    // ==========================================
    // PROCESAR ERRORES SOAP
    // ==========================================

    private function handleSoapFault(
        string $method,
        SoapFault $exception,
    ): never {

        $faultCode = (string) (
            $exception->faultcode ?? 'unknown'
        );

        $faultMessage = $exception->getMessage();

        // Descartar el cliente para la próxima operación.

        $this->soap = null;

        // ==========================================
        // RESULTADO INCIERTO
        // ==========================================

        if ($this->isAuthorizationMethod($method)) {
            throw new ConnectionException(
                "No se pudo confirmar el resultado "
                    . "de {$method}. "
                    . "Código SOAP: {$faultCode}. "
                    . 'Debe consultar el estado de la operación '
                    . 'antes de volver a enviarla.',
                ConnectionException::UNCERTAIN_RESULT,
                $exception,
            );
        }

        // ==========================================
        // ERRORES DE COMUNICACIÓN
        // ==========================================

        if (
            in_array(
                strtolower($faultCode),
                ['http', 'wsdl'],
                true,
            )
        ) {
            throw new ConnectionException(
                "Error de comunicación con WSFE "
                    . "en {$method}. "
                    . "Código SOAP: {$faultCode}.",
                ConnectionException::REQUEST_FAILED,
                $exception,
            );
        }

        // ==========================================
        // ERROR SOAP DEL SERVICIO
        // ==========================================

        throw new WebServiceException(
            message: "Error SOAP de WSFE en {$method}. "
                . "Código: {$faultCode}. {$faultMessage}",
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
    // PROCESAR RESPUESTA INVÁLIDA
    // ==========================================

    private function handleInvalidResponse(
        string $method
    ): never {

        if ($this->isAuthorizationMethod($method)) {
            throw new ConnectionException(
                "WSFE devolvió una respuesta inválida "
                    . "en {$method}. "
                    . 'No se puede confirmar el resultado. '
                    . 'Debe consultar la operación antes '
                    . 'de volver a enviarla.',
                ConnectionException::UNCERTAIN_RESULT,
            );
        }

        throw new WebServiceException(
            message: "Respuesta inválida de WSFE en {$method}.",
            service: self::SERVICE,
            operation: $method,
        );
    }

    // ==========================================
    // IDENTIFICAR OPERACIONES DE AUTORIZACIÓN
    // ==========================================

    private function isAuthorizationMethod(
        string $method
    ): bool {

        return in_array(
            strtolower($method),
            array_map(
                'strtolower',
                self::AUTHORIZATION_METHODS,
            ),
            true,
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

        $errors = $this->errors($result);

        $messages = [];

        $allowedCodes = array_map(
            'strval',
            $allowedErrorCodes,
        );

        foreach ($errors as $error) {

            if (
                !is_array($error)
                || !isset($error['Code'])
                || (
                    !is_string($error['Code'])
                    && !is_int($error['Code'])
                )
                || !isset($error['Msg'])
                || !is_string($error['Msg'])
            ) {
                $this->handleInvalidResponse($method);
            }

            $code = (string) $error['Code'];

            if (in_array($code, $allowedCodes, true)) {
                continue;
            }

            $message = $error['Msg'];

            $messages[] = "[{$code}] {$message}";
        }

        if ($messages === []) {
            return;
        }

        // Conservar todos los errores originales de ARCA,
        // incluidos los códigos permitidos.

        throw new WebServiceException(
            message: "Error de ARCA en {$method}: "
                . implode(' | ', $messages),
            service: self::SERVICE,
            operation: $method,
            errors: $errors,
            events: $this->events($result),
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

        throw new WebServiceException(
            message: 'Formato de lista SOAP inválido.',
            service: self::SERVICE,
            operation: 'normalizeList',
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
