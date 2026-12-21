<?php

declare(strict_types=1);

namespace Webso\Arca\Transport;

use SoapClient;
use SoapFault;
use Webso\Arca\Exceptions\ConnectionException;
use Webso\Arca\Exceptions\ValidationException;
use Webso\Arca\Contracts\SoapClientFactoryInterface;

final readonly class SoapClientFactory implements SoapClientFactoryInterface
{
    public function __construct(
        private int $connectionTimeout = 15,
        private bool $cacheWsdl = true,
    ) {
        if ($this->connectionTimeout < 1) {
            throw new ValidationException(
                'El tiempo de conexión debe ser mayor a cero.',
                ValidationException::INVALID_CONFIGURATION,
            );
        }
    }

    // ==========================================
    // CREAR CLIENTE SOAP
    // ==========================================

    public function create(
        string $wsdl,
        string $endpoint,
    ): SoapClient {

        $this->validateEndpoint($wsdl);

        $this->validateEndpoint($endpoint);

        $context = stream_context_create([
            'ssl' => [
                'verify_peer' => true,
                'verify_peer_name' => true,
                'allow_self_signed' => false,
            ],
        ]);

        try {
            return new SoapClient(
                $wsdl,
                [
                    'location' => $endpoint,

                    'soap_version' => SOAP_1_1,

                    'encoding' => 'UTF-8',

                    'exceptions' => true,

                    'trace' => false,

                    'connection_timeout' =>
                    $this->connectionTimeout,

                    'cache_wsdl' => $this->cacheWsdl
                        ? WSDL_CACHE_BOTH
                        : WSDL_CACHE_NONE,

                    'features' => SOAP_SINGLE_ELEMENT_ARRAYS,

                    'stream_context' => $context,

                    'user_agent' => 'Webso ARCA SDK',
                ]
            );
        } catch (SoapFault $exception) {

            $faultCode = (string) (
                $exception->faultcode ?? 'unknown'
            );

            if (strtolower($faultCode) === 'wsdl') {
                throw new ConnectionException(
                    sprintf(
                        'No se pudo cargar el WSDL del servicio web. '
                            . 'Código SOAP: %s.',
                        $faultCode,
                    ),
                    ConnectionException::WSDL_LOAD_FAILED,
                    $exception,
                );
            }

            throw new ConnectionException(
                sprintf(
                    'No se pudo inicializar el cliente SOAP. '
                        . 'Código SOAP: %s.',
                    $faultCode,
                ),
                ConnectionException::SOAP_CLIENT_FAILED,
                $exception,
            );
        }
    }

    // ==========================================
    // VALIDAR ENDPOINT
    // ==========================================

    private function validateEndpoint(
        string $endpoint
    ): void {

        if (
            !filter_var($endpoint, FILTER_VALIDATE_URL)
            || parse_url($endpoint, PHP_URL_SCHEME) !== 'https'
        ) {
            throw new ValidationException(
                'El servicio web debe utilizar una dirección HTTPS válida.',
                ValidationException::INVALID_CONFIGURATION,
            );
        }
    }
}
