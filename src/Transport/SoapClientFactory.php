<?php

declare(strict_types=1);

namespace Webso\Arca\Transport;

use InvalidArgumentException;
use SoapClient;

final readonly class SoapClientFactory
{
    public function __construct(
        private int $connectionTimeout = 15,
        private bool $cacheWsdl = true,
    ) {
        if ($this->connectionTimeout < 1) {
            throw new InvalidArgumentException(
                'El tiempo de conexión debe ser mayor a cero.'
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

        $this->validateEndpoint($endpoint);

        $context = stream_context_create([
            'ssl' => [
                'verify_peer' => true,
                'verify_peer_name' => true,
                'allow_self_signed' => false,
            ],
        ]);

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
            throw new InvalidArgumentException(
                'El servicio web debe utilizar una dirección HTTPS válida.'
            );
        }
    }
}
